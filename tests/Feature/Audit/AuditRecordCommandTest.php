<?php

use App\Models\AuditLog;

it('records backup.completed with payload and no user', function () {
    $this->artisan('audit:record', [
        'action' => 'backup.completed',
        '--payload' => '{"file":"pos-2026-12-16.sql.gz","size_bytes":1234,"trigger":"scheduled"}',
    ])->assertSuccessful();

    $log = AuditLog::query()->sole();

    expect($log->action)->toBe('backup.completed')
        ->and($log->user_id)->toBeNull()
        ->and($log->payload)->toEqual(['file' => 'pos-2026-12-16.sql.gz', 'size_bytes' => 1234, 'trigger' => 'scheduled']);
});

it('records backup.failed without a payload', function () {
    $this->artisan('audit:record', ['action' => 'backup.failed'])->assertSuccessful();

    expect(AuditLog::query()->where('action', 'backup.failed')->sole()->payload)->toBeNull();
});

it('rejects actions outside the backup allowlist', function (string $action) {
    $this->artisan('audit:record', ['action' => $action])->assertFailed();

    expect(AuditLog::query()->count())->toBe(0);
})->with(['sale.voided', 'audit.purged', 'backup.deleted', 'backup.', 'BACKUP.COMPLETED']);

it('rejects an invalid json payload', function (string $payload) {
    $this->artisan('audit:record', ['action' => 'backup.completed', '--payload' => $payload])->assertFailed();

    expect(AuditLog::query()->count())->toBe(0);
})->with(['{not json', '"just a string"', '[1,2,3]']);

it('rejects a payload containing password, pin or token keys', function (string $payload) {
    $this->artisan('audit:record', ['action' => 'backup.failed', '--payload' => $payload])->assertFailed();

    expect(AuditLog::query()->count())->toBe(0);
})->with([
    '{"password":"x"}',
    '{"db":{"pin":"123456"}}',
    '{"api_token":"abc"}',
]);
