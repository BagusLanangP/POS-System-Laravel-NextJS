<?php

use App\Enums\Role;
use App\Exceptions\AuditPurgeLockedException;
use App\Exceptions\AuditPurgePinFailedException;
use App\Exceptions\AuditPurgeTooRecentException;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditPurgeService;
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    config()->set('audit.min_purge_age_days', 30);
    $this->owner = User::factory()->role(Role::Owner)->withPin('123456')->create();
    Sanctum::actingAs($this->owner);
    RateLimiter::clear('audit-purge-pin:'.$this->owner->id);
});

/** Sisipkan baris log berumur $days hari (insert diizinkan trigger). */
function logAged(int $days, string $action = 'sale.created', ?array $payload = ['x' => 1]): int
{
    return DB::table('audit_logs')->insertGetId([
        'user_id' => null,
        'action' => $action,
        'payload' => json_encode($payload),
        'created_at' => now()->subDays($days),
    ]);
}

function cutoff(int $daysAgo = 31): CarbonImmutable
{
    return CarbonImmutable::now()->subDays($daysAgo)->startOfDay();
}

it('rejects UPDATE and direct DELETE on audit_logs', function () {
    $id = logAged(100);

    expect(fn () => DB::transaction(fn () => DB::update('update audit_logs set action = ? where id = ?', ['x', $id])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::delete('delete from audit_logs where id = ?', [$id])))
        ->toThrow(QueryException::class, 'append-only');
    expect(AuditLog::query()->whereKey($id)->exists())->toBeTrue();
});

it('rejects purge_audit_logs below the 30 day floor', function () {
    logAged(5);

    expect(fn () => DB::transaction(fn () => DB::select('select purge_audit_logs(?, ?)', [now()->subDays(5), 30])))
        ->toThrow(QueryException::class, 'newer than 30 days');
});

it('rejects p_min_days below 30', function () {
    logAged(100);

    expect(fn () => DB::transaction(fn () => DB::select('select purge_audit_logs(?, ?)', [now()->subDays(100), 7])))
        ->toThrow(QueryException::class, 'at least 30 days');
});

it('keeps the floor even if the purge flag is set by hand', function () {
    $recent = logAged(5);

    expect(fn () => DB::transaction(function () {
        DB::statement("select set_config('app.audit_purge', 'on', true)");
        DB::delete('delete from audit_logs');
    }))->toThrow(QueryException::class, 'retention floor');

    expect(AuditLog::query()->whereKey($recent)->exists())->toBeTrue();
});

it('deletes only rows older than the cutoff', function () {
    $old = logAged(60);
    $edge = logAged(10);

    $result = app(AuditPurgeService::class)->purge($this->owner, cutoff(31), '123456');

    expect($result['deleted'])->toBe(1)
        ->and(AuditLog::query()->whereKey($old)->exists())->toBeFalse()
        ->and(AuditLog::query()->whereKey($edge)->exists())->toBeTrue();
});

it('writes an archive csv whose row count and sha256 match', function () {
    logAged(60, 'price.updated');
    logAged(45, 'sale.created');

    $result = app(AuditPurgeService::class)->purge($this->owner, cutoff(31), '123456');

    $path = Storage::disk('local')->path($result['archive_file']);
    $lines = array_filter(explode("\n", trim(file_get_contents($path))));

    expect($result['deleted'])->toBe(2)
        ->and(count($lines))->toBe(3) // header + 2 baris
        ->and(hash_file('sha256', $path))->toBe($result['archive_sha256'])
        ->and(file_get_contents($path))->toContain('price.updated')->toContain('Harga');
});

it('records audit.purged with count, before and archive info', function () {
    logAged(60);

    $result = app(AuditPurgeService::class)->purge($this->owner, cutoff(31), '123456');

    $log = AuditLog::query()->where('action', 'audit.purged')->sole();

    expect($log->user_id)->toBe($this->owner->id)
        ->and($log->payload)->toMatchArray([
            'deleted_count' => 1,
            'archive_file' => $result['archive_file'],
            'archive_sha256' => $result['archive_sha256'],
        ])
        ->and($log->payload)->toHaveKey('before');
});

it('rolls back everything when the archive count differs from the deleted count', function () {
    $id = logAged(60);

    $this->app->bind(AuditPurgeService::class, fn () => new class(app(AuditService::class)) extends AuditPurgeService
    {
        protected function writeArchive(CarbonImmutable $before, string $relativePath): array
        {
            [$count, $sha] = parent::writeArchive($before, $relativePath);

            return [$count + 1, $sha];
        }
    });

    expect(fn () => app(AuditPurgeService::class)->purge($this->owner, cutoff(31), '123456'))
        ->toThrow(RuntimeException::class);

    expect(AuditLog::query()->whereKey($id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'audit.purged')->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles('audit-archives'))->toBe([]);
});

it('rejects a cutoff newer than the floor without touching any row', function () {
    $id = logAged(60);

    expect(fn () => app(AuditPurgeService::class)->purge($this->owner, cutoff(5), '123456'))
        ->toThrow(AuditPurgeTooRecentException::class);

    expect(AuditLog::query()->whereKey($id)->exists())->toBeTrue();
});

it('rejects a wrong pin, records audit.purge_pin_failed without the pin', function () {
    logAged(60);

    expect(fn () => app(AuditPurgeService::class)->purge($this->owner, cutoff(31), '000000'))
        ->toThrow(AuditPurgePinFailedException::class);

    $log = AuditLog::query()->where('action', 'audit.purge_pin_failed')->sole();

    expect($log->user_id)->toBe($this->owner->id)
        ->and(json_encode($log->payload))->not->toContain('000000')->not->toContain('123456')
        ->and(AuditLog::query()->where('action', 'audit.purged')->exists())->toBeFalse();
});

it('locks the owner after 5 wrong pins, even for the right pin', function () {
    logAged(60);
    $service = app(AuditPurgeService::class);

    foreach (range(1, 5) as $_) {
        expect(fn () => $service->purge($this->owner, cutoff(31), '000000'))
            ->toThrow(AuditPurgePinFailedException::class);
    }

    expect(fn () => $service->purge($this->owner, cutoff(31), '123456'))
        ->toThrow(AuditPurgeLockedException::class);
});

it('uses the owner own pin, not someone else pin', function () {
    logAged(60);
    User::factory()->role(Role::Owner)->withPin('999999')->create();

    expect(fn () => app(AuditPurgeService::class)->purge($this->owner, cutoff(31), '999999'))
        ->toThrow(AuditPurgePinFailedException::class);
});

it('fails the pin check when the owner has no pin', function () {
    $noPin = User::factory()->role(Role::Owner)->create(['pin_hash' => null]);

    expect(fn () => app(AuditPurgeService::class)->purge($noPin, cutoff(31), '123456'))
        ->toThrow(AuditPurgePinFailedException::class);
});

it('raises the floor from config but never below 30', function () {
    $service = app(AuditPurgeService::class);

    config()->set('audit.min_purge_age_days', 90);
    expect($service->minDays())->toBe(90);

    config()->set('audit.min_purge_age_days', 7);
    expect($service->minDays())->toBe(30);
});

it('previews the number of purgeable rows', function () {
    logAged(60);
    logAged(45);
    logAged(3);

    $preview = app(AuditPurgeService::class)->preview(cutoff(31));

    expect($preview['count'])->toBe(2)
        ->and($preview['oldest_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/')
        ->and($preview['newest_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/');
});
