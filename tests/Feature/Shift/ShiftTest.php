<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Shift;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create();
});

it('opens a shift for a cashier with expected_cash equal to opening_cash', function () {
    $cashier = actingAsRole(Role::Cashier, $this->outlet);

    $this->postJson('/api/v1/shifts', ['opening_cash' => 200000])
        ->assertCreated()
        ->assertJsonPath('message', 'Shift dibuka.')
        ->assertJsonPath('data.opening_cash', 200000)
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.cashier.id', $cashier->id);

    $shift = Shift::query()->sole();
    expect($shift->outlet_id)->toBe($this->outlet->id)
        ->and($shift->cashier_id)->toBe($cashier->id)
        ->and($shift->expected_cash)->toBe(200000)
        ->and(AuditLog::query()->where('action', 'shift.opened')->count())->toBe(1);
});

it('rejects opening a second shift', function () {
    actingAsRole(Role::Cashier, $this->outlet);
    $this->postJson('/api/v1/shifts', ['opening_cash' => 100000])->assertCreated();

    $this->postJson('/api/v1/shifts', ['opening_cash' => 100000])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'SHIFT_ALREADY_OPEN');

    expect(Shift::query()->count())->toBe(1);
});

it('forbids non-cashier roles from opening a shift', function (Role $role) {
    actingAsRole($role, $this->outlet);

    $this->postJson('/api/v1/shifts', ['opening_cash' => 100000])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'SELLING_NOT_ALLOWED');
})->with([Role::Admin, Role::StoreHead, Role::Supervisor]);

it('validates opening_cash', function () {
    actingAsRole(Role::Cashier, $this->outlet);

    $this->postJson('/api/v1/shifts', ['opening_cash' => -1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('opening_cash', 'error.errors');
});

it('returns the current shift without expected_cash for the cashier', function () {
    actingAsRole(Role::Cashier, $this->outlet);
    $this->postJson('/api/v1/shifts', ['opening_cash' => 200000]);

    $response = $this->getJson('/api/v1/shifts/current')
        ->assertOk()
        ->assertJsonPath('message', 'Shift aktif.')
        ->assertJsonPath('data.opening_cash', 200000)
        ->assertJsonPath('data.stale', false);

    expect($response->json('data'))->not->toHaveKey('expected_cash')
        ->and($response->json('data'))->not->toHaveKey('difference');
});

it('returns null when the cashier has no open shift', function () {
    actingAsRole(Role::Cashier, $this->outlet);

    $this->getJson('/api/v1/shifts/current')
        ->assertOk()
        ->assertJsonPath('data', null);
});

it('closes own shift and reports the difference', function () {
    $cashier = actingAsRole(Role::Cashier, $this->outlet);
    $id = $this->postJson('/api/v1/shifts', ['opening_cash' => 200000])->json('data.id');

    $this->postJson("/api/v1/shifts/{$id}/close", ['counted_cash' => 195000])
        ->assertOk()
        ->assertJsonPath('message', 'Shift ditutup.')
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.expected_cash', 200000)
        ->assertJsonPath('data.counted_cash', 195000)
        ->assertJsonPath('data.difference', -5000);

    $shift = Shift::query()->findOrFail($id);
    expect($shift->closed_at)->not->toBeNull();

    $audit = AuditLog::query()->where('action', 'shift.closed')->sole();
    expect($audit->payload['closed_by'])->toBe($cashier->id);
});

it('rejects closing a shift that is already closed', function () {
    actingAsRole(Role::Cashier, $this->outlet);
    $id = $this->postJson('/api/v1/shifts', ['opening_cash' => 0])->json('data.id');
    $this->postJson("/api/v1/shifts/{$id}/close", ['counted_cash' => 0])->assertOk();

    $this->postJson("/api/v1/shifts/{$id}/close", ['counted_cash' => 0])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'SHIFT_NOT_OPEN');
});

it('lets a supervisor of the same outlet force-close a cashier shift with a note', function () {
    actingAsRole(Role::Cashier, $this->outlet);
    $id = $this->postJson('/api/v1/shifts', ['opening_cash' => 100000])->json('data.id');

    actingAsRole(Role::Supervisor, $this->outlet);

    $this->postJson("/api/v1/shifts/{$id}/close", ['counted_cash' => 100000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('closing_note', 'error.errors');

    $this->postJson("/api/v1/shifts/{$id}/close", ['counted_cash' => 100000, 'closing_note' => 'Kasir lupa tutup'])
        ->assertOk()
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.closing_note', 'Kasir lupa tutup');
});

it('forbids closing a shift of another cashier or another outlet', function () {
    actingAsRole(Role::Cashier, $this->outlet);
    $id = $this->postJson('/api/v1/shifts', ['opening_cash' => 100000])->json('data.id');

    actingAsRole(Role::Cashier, $this->outlet);
    $this->postJson("/api/v1/shifts/{$id}/close", ['counted_cash' => 1, 'closing_note' => 'x'])->assertForbidden();

    actingAsRole(Role::Supervisor, Outlet::factory()->create());
    $this->postJson("/api/v1/shifts/{$id}/close", ['counted_cash' => 1, 'closing_note' => 'x'])->assertForbidden();

    expect(Shift::query()->findOrFail($id)->status->value)->toBe('open');
});
