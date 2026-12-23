<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CashCategory;
use App\Models\Outlet;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create();
});

it('provides the default categories to a cashier', function () {
    actingAsRole(Role::Cashier, $this->outlet);

    $names = collect($this->getJson('/api/v1/cash-categories')->assertOk()->json('data'))
        ->map(fn (array $c) => $c['direction'].':'.$c['name']);

    expect($names->all())->toContain('out:Belanja barang', 'out:Paket', 'out:Arisan', 'out:Setoran ke kepala toko', 'out:Lainnya', 'in:Tambah uang receh', 'in:Lainnya');
});

it('lets an admin add, rename and deactivate a category', function () {
    actingAsRole(Role::Admin, $this->outlet);

    $id = $this->postJson('/api/v1/cash-categories', ['name' => ' Parkir ', 'direction' => 'out'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Parkir')
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');

    $this->patchJson("/api/v1/cash-categories/{$id}", ['name' => 'Parkir motor', 'is_active' => false, 'direction' => 'in'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Parkir motor')
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.direction', 'out');

    expect(AuditLog::query()->whereIn('action', ['cash_category.created', 'cash_category.updated'])->count())->toBe(2);
});

it('rejects a duplicate name in the same direction', function () {
    actingAsRole(Role::Admin, $this->outlet);

    $this->postJson('/api/v1/cash-categories', ['name' => 'paket', 'direction' => 'out'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('forbids non-admins from changing categories', function (Role $role) {
    actingAsRole($role, $this->outlet);
    $category = CashCategory::query()->firstOrFail();

    $this->postJson('/api/v1/cash-categories', ['name' => 'X', 'direction' => 'out'])->assertForbidden();
    $this->patchJson("/api/v1/cash-categories/{$category->id}", ['name' => 'X'])->assertForbidden();
})->with([Role::Cashier, Role::Supervisor, Role::StoreHead]);
