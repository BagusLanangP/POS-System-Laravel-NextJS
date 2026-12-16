<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2026-12-16 06:00:00 UTC'); // 14:00 WITA
});

/** Sisipkan satu baris log pada waktu tertentu. */
function seedLog(array $attrs = []): int
{
    return DB::table('audit_logs')->insertGetId(array_merge([
        'user_id' => null,
        'action' => 'sale.created',
        'subject_type' => null,
        'subject_id' => null,
        'payload' => json_encode(['x' => 1]),
        'ip' => '127.0.0.1',
        'created_at' => now(),
    ], $attrs));
}

it('forbids cashier, supervisor and store head', function (Role $role) {
    actingAsRole($role);

    $this->getJson('/api/v1/audit-logs')->assertForbidden();
    $this->getJson('/api/v1/audit-logs/actions')->assertForbidden();
    $this->getJson('/api/v1/audit-logs/export')->assertForbidden();
})->with([Role::Cashier, Role::Supervisor, Role::StoreHead]);

it('requires authentication', function () {
    $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
});

it('lets admin and owner list newest first, paginated', function (Role $role) {
    actingAsRole($role);
    $a = seedLog(['created_at' => now()->subHours(3)]);
    $b = seedLog(['created_at' => now()->subHours(1)]);
    $c = seedLog(['created_at' => now()->subHours(2)]);

    $this->getJson('/api/v1/audit-logs?per_page=2')
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $b)
        ->assertJsonPath('data.1.id', $c);
})->with([Role::Admin, Role::Owner]);

it('defaults to the last 30 days', function () {
    actingAsRole(Role::Admin);
    $recent = seedLog(['created_at' => now()->subDays(29)]);
    seedLog(['created_at' => now()->subDays(45)]);

    $this->getJson('/api/v1/audit-logs')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $recent);
});

it('filters by inclusive date range in the store timezone', function () {
    actingAsRole(Role::Admin);
    // 2026-12-10 23:30 WITA = 15:30 UTC (masih tanggal 10 di toko)
    $inside = seedLog(['created_at' => '2026-12-10 15:30:00']);
    // 2026-12-11 00:30 WITA = 2026-12-10 16:30 UTC (sudah tanggal 11 di toko)
    seedLog(['created_at' => '2026-12-10 16:30:00']);
    seedLog(['created_at' => '2026-12-09 10:00:00']);

    $this->getJson('/api/v1/audit-logs?from=2026-12-10&to=2026-12-10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inside);
});

it('rejects an inverted date range', function () {
    actingAsRole(Role::Admin);

    $this->getJson('/api/v1/audit-logs?from=2026-12-10&to=2026-12-01')->assertUnprocessable();
});

it('filters by user, action list, group and subject', function () {
    actingAsRole(Role::Admin);
    $kasir = User::factory()->role(Role::Cashier)->create(['name' => 'Budi Kasir', 'username' => 'budi']);
    $x = seedLog(['user_id' => $kasir->id, 'action' => 'sale.voided', 'subject_type' => 'sale', 'subject_id' => 7]);
    seedLog(['action' => 'price.updated', 'subject_type' => 'product', 'subject_id' => 3]);
    seedLog(['action' => 'auth.login_failed']);

    $this->getJson("/api/v1/audit-logs?user_id={$kasir->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $x);
    $this->getJson('/api/v1/audit-logs?action[]=price.updated&action[]=sale.voided')->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/audit-logs?group=Keamanan')->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'auth.login_failed');
    $this->getJson('/api/v1/audit-logs?subject_type=product&subject_id=3')->assertJsonCount(1, 'data');
});

it('searches actor name and payload text', function () {
    actingAsRole(Role::Admin);
    $kasir = User::factory()->role(Role::Cashier)->create(['name' => 'Budi Santoso', 'username' => 'budi01']);
    seedLog(['user_id' => $kasir->id]);
    seedLog(['payload' => json_encode(['reason' => 'salah scan barang'])]);
    seedLog(['payload' => json_encode(['reason' => 'lain'])]);

    $this->getJson('/api/v1/audit-logs?q=santoso')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/audit-logs?q=salah%20scan')->assertJsonCount(1, 'data');
});

it('treats a percent sign in the search as plain text', function () {
    actingAsRole(Role::Admin);
    seedLog(['payload' => json_encode(['note' => 'diskon 50% hari ini'])]);
    seedLog(['payload' => json_encode(['note' => 'biasa'])]);

    $this->getJson('/api/v1/audit-logs?q=%25')->assertJsonCount(1, 'data');
});

it('shows a system actor as null and returns label and group', function () {
    actingAsRole(Role::Admin);
    seedLog(['action' => 'backup.completed', 'ip' => null]);
    $kasir = User::factory()->role(Role::Cashier)->create(['name' => 'Budi', 'username' => 'budi']);
    seedLog(['user_id' => $kasir->id, 'action' => 'price.updated']);

    $rows = collect($this->getJson('/api/v1/audit-logs')->assertOk()->json('data'))->keyBy('action');

    expect($rows['backup.completed']['actor'])->toBeNull()
        ->and($rows['backup.completed']['label'])->toBe('Backup berhasil')
        ->and($rows['backup.completed']['group'])->toBe('Sistem')
        ->and($rows['price.updated']['actor'])->toMatchArray(['id' => $kasir->id, 'name' => 'Budi', 'username' => 'budi'])
        ->and($rows['price.updated'])->toHaveKeys(['id', 'created_at', 'subject_type', 'subject_id', 'ip', 'payload']);
});

it('shows an unknown action with its code as label', function () {
    actingAsRole(Role::Admin);
    seedLog(['action' => 'future.thing']);

    $this->getJson('/api/v1/audit-logs')
        ->assertJsonPath('data.0.label', 'future.thing')
        ->assertJsonPath('data.0.group', 'Lainnya');
});

it('returns the action catalog with labels and groups', function () {
    actingAsRole(Role::Owner);

    $response = $this->getJson('/api/v1/audit-logs/actions')->assertOk();

    $byCode = collect($response->json('data'))->keyBy('code');

    expect($byCode['sale.voided'])->toMatchArray(['label' => 'Penjualan dibatalkan (void)', 'group' => 'Penjualan'])
        ->and($byCode)->toHaveKeys(['backup.completed', 'auth.login_failed', 'product.created', 'audit.purged']);
});

it('exports csv with the filters and records audit.exported', function () {
    $admin = actingAsRole(Role::Admin);
    seedLog(['action' => 'price.updated', 'subject_type' => 'product', 'subject_id' => 3, 'payload' => json_encode(['old' => ['price' => 100]])]);
    seedLog(['action' => 'sale.created']);

    $response = $this->get('/api/v1/audit-logs/export?action[]=price.updated')->assertOk();
    $csv = $response->streamedContent();

    expect($response->headers->get('content-type'))->toContain('text/csv')
        ->and($response->headers->get('content-disposition'))->toContain('log-aktivitas-')
        ->and($csv)->toContain('waktu,pelaku,aksi_kode,aksi_label,objek,ip,payload')
        ->toContain('price.updated')->toContain('Harga diubah')->toContain('product#3')
        ->not->toContain('sale.created');

    $log = AuditLog::query()->where('action', 'audit.exported')->sole();

    expect($log->user_id)->toBe($admin->id)
        ->and($log->payload['row_count'])->toBe(1)
        ->and($log->payload['filters']['action'])->toBe(['price.updated']);
});

it('never puts secrets sent in earlier requests into the csv', function () {
    actingAsRole(Role::Admin);
    $outlet = Outlet::factory()->create();

    $this->postJson('/api/v1/users', [
        'name' => 'Spv', 'username' => 'spv01', 'password' => 'super-rahasia-123',
        'role' => 'supervisor', 'outlet_id' => $outlet->id, 'pin' => '482913',
    ])->assertCreated();

    $csv = $this->get('/api/v1/audit-logs/export')->assertOk()->streamedContent();

    expect($csv)->toContain('user.created')->not->toContain('super-rahasia-123')->not->toContain('482913');
});

it('returns 422 when the export exceeds the row limit', function () {
    actingAsRole(Role::Admin);
    config()->set('audit.export_max_rows', 2);
    seedLog();
    seedLog();
    seedLog();

    $this->getJson('/api/v1/audit-logs/export')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'AUDIT_EXPORT_TOO_LARGE');

    expect(AuditLog::query()->where('action', 'audit.exported')->exists())->toBeFalse();
});

it('neutralises spreadsheet formulas in csv cells', function () {
    actingAsRole(Role::Admin);
    seedLog(['subject_type' => '=HYPERLINK("http://evil","x")', 'subject_id' => 1]);
    seedLog(['subject_type' => '@SUM(1)', 'subject_id' => 2]);
    seedLog(['subject_type' => '-2+3', 'subject_id' => 3]);

    $csv = $this->get('/api/v1/audit-logs/export')->assertOk()->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")->toContain("'@SUM(1)#2")->toContain("'-2+3#3")
        ->not->toContain(',=HYPERLINK')->not->toContain(',@SUM')->not->toContain(',-2+3');
});
