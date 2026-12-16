<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-12-16 06:00:00 UTC'); // 14:00 WITA
    Storage::fake('local');
    config()->set('audit.min_purge_age_days', 30);
    $this->owner = User::factory()->role(Role::Owner)->withPin('123456')->create();
    Sanctum::actingAs($this->owner);
    RateLimiter::clear('audit-purge-pin:'.$this->owner->id);
});

function oldLogRow(int $days): int
{
    return DB::table('audit_logs')->insertGetId([
        'action' => 'sale.created',
        'payload' => json_encode(['x' => 1]),
        'created_at' => now()->subDays($days),
    ]);
}

it('forbids admin from purge and purgeable', function () {
    Sanctum::actingAs(User::factory()->role(Role::Admin)->create());

    $this->getJson('/api/v1/audit-logs/purgeable?before=2026-10-01')->assertForbidden();
    $this->postJson('/api/v1/audit-logs/purge', ['before' => '2026-10-01', 'pin' => '123456'])->assertForbidden();
});

it('previews the purgeable count for the owner', function () {
    oldLogRow(60);
    oldLogRow(45);
    oldLogRow(3);

    $this->getJson('/api/v1/audit-logs/purgeable?before=2026-11-10')
        ->assertOk()
        ->assertJsonPath('data.count', 2)
        ->assertJsonPath('data.min_days', 30)
        ->assertJsonStructure(['data' => ['count', 'oldest_at', 'newest_at', 'min_days', 'latest_allowed_before']]);
});

it('rejects a cutoff newer than the floor with 422', function () {
    $id = oldLogRow(60);

    // hari ini 2026-12-16; batas paling baru yang boleh = 2026-11-16
    $this->getJson('/api/v1/audit-logs/purgeable?before=2026-11-17')->assertUnprocessable();
    $this->postJson('/api/v1/audit-logs/purge', ['before' => '2026-12-10', 'pin' => '123456'])->assertUnprocessable();

    expect(AuditLog::query()->whereKey($id)->exists())->toBeTrue();
});

it('purges with the correct pin and returns archive info', function () {
    oldLogRow(60);
    oldLogRow(45);
    $keep = oldLogRow(3);

    $response = $this->postJson('/api/v1/audit-logs/purge', ['before' => '2026-11-10', 'pin' => '123456'])
        ->assertOk()
        ->assertJsonPath('data.deleted', 2)
        ->assertJsonStructure(['data' => ['deleted', 'archive_file', 'archive_sha256']]);

    Storage::disk('local')->assertExists($response->json('data.archive_file'));

    expect(AuditLog::query()->whereKey($keep)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'audit.purged')->count())->toBe(1);
});

it('returns 403 for a wrong pin and 429 when locked', function () {
    oldLogRow(60);

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/audit-logs/purge', ['before' => '2026-11-10', 'pin' => '000000'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUDIT_PURGE_PIN_FAILED');
    }

    $this->postJson('/api/v1/audit-logs/purge', ['before' => '2026-11-10', 'pin' => '123456'])
        ->assertStatus(429);
});

it('requires before and pin', function () {
    $this->postJson('/api/v1/audit-logs/purge', [])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['before', 'pin']]]);
});

it('does not log the pin in the audit payload of a failed attempt', function () {
    $this->postJson('/api/v1/audit-logs/purge', ['before' => '2026-11-10', 'pin' => '654321'])->assertForbidden();

    $row = AuditLog::query()->where('action', 'audit.purge_pin_failed')->sole();

    expect(json_encode($row->payload))->not->toContain('654321')
        ->and($row->user_id)->toBe($this->owner->id);
});
