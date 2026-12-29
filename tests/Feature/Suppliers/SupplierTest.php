<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Supplier;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create();
});

it('lets stock managers add, edit and deactivate a supplier', function (Role $role) {
    actingAsRole($role, $this->outlet);

    $id = $this->postJson('/api/v1/suppliers', [
        'name' => ' CV Sumber Minuman ', 'phone' => '0812', 'address' => 'Denpasar', 'note' => '',
    ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'CV Sumber Minuman')
        ->assertJsonPath('data.note', null)
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');

    $this->patchJson("/api/v1/suppliers/{$id}", ['name' => 'CV SUMBER MINUMAN', 'phone' => null])
        ->assertOk()
        ->assertJsonPath('data.name', 'CV SUMBER MINUMAN')
        ->assertJsonPath('data.phone', null)
        ->assertJsonPath('data.address', 'Denpasar');

    $this->patchJson("/api/v1/suppliers/{$id}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect(AuditLog::query()->where('action', 'supplier.created')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'supplier.updated')->count())->toBe(2);
})->with([Role::Owner, Role::Admin, Role::StoreHead]);

it('lists active and inactive suppliers by name', function () {
    Supplier::factory()->create(['name' => 'beta']);
    Supplier::factory()->inactive()->create(['name' => 'Alfa']);
    Supplier::factory()->create(['name' => 'Citra']);
    actingAsRole(Role::StoreHead, $this->outlet);

    $names = collect($this->getJson('/api/v1/suppliers')->assertOk()->json('data'))->pluck('name');

    expect($names->all())->toBe(['Alfa', 'beta', 'Citra']);
});

it('rejects an empty or duplicate name regardless of case', function () {
    Supplier::factory()->inactive()->create(['name' => 'CV Sumber']);
    $other = Supplier::factory()->create();
    actingAsRole(Role::Admin);

    foreach (['', 'cv sumber'] as $name) {
        $this->postJson('/api/v1/suppliers', ['name' => $name])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['errors' => ['name']]]);
        $this->patchJson("/api/v1/suppliers/{$other->id}", ['name' => $name])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['errors' => ['name']]]);
    }

    expect(Supplier::count())->toBe(2);
});

it('forbids supervisors and cashiers', function (Role $role) {
    $supplier = Supplier::factory()->create();
    actingAsRole($role, $this->outlet);

    $this->getJson('/api/v1/suppliers')->assertForbidden();
    $this->postJson('/api/v1/suppliers', ['name' => 'X'])->assertForbidden();
    $this->patchJson("/api/v1/suppliers/{$supplier->id}", ['name' => 'X'])->assertForbidden();
})->with([Role::Supervisor, Role::Cashier]);

it('returns not found for a non-numeric supplier id', function () {
    actingAsRole(Role::Admin);

    $this->patchJson('/api/v1/suppliers/abc', ['name' => 'X'])->assertNotFound();
});
