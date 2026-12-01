<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;

function outletPayload(array $overrides = []): array
{
    return array_merge([
        'code' => 'DPS01',
        'name' => 'Gerai Denpasar 1',
        'year_established' => 2015,
        'phone' => '0361123456',
        'address' => 'Jl. Teuku Umar No. 1',
        'timezone' => 'Asia/Makassar',
    ], $overrides);
}

it('lets an admin list all outlets with pagination meta', function () {
    Outlet::factory()->count(3)->create();
    actingAsRole(Role::Admin);

    $this->getJson('/api/v1/outlets')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3);
});

it('only shows a non-admin their own outlet in the list', function () {
    $own = Outlet::factory()->create();
    Outlet::factory()->count(2)->create();
    actingAsRole(Role::Cashier, $own);

    $this->getJson('/api/v1/outlets')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own->id);
});

it('lets an admin create an outlet', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/outlets', outletPayload())
        ->assertCreated()
        ->assertJsonPath('data.code', 'DPS01')
        ->assertJsonPath('data.phone', '0361123456')
        ->assertJsonPath('data.is_active', true);

    $this->assertDatabaseHas('outlets', ['code' => 'DPS01', 'timezone' => 'Asia/Makassar']);
});

it('normalizes the outlet code to uppercase', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/outlets', outletPayload(['code' => 'kut01']))
        ->assertCreated()
        ->assertJsonPath('data.code', 'KUT01');
});

it('rejects a duplicate outlet code', function () {
    Outlet::factory()->create(['code' => 'DPS01']);
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/outlets', outletPayload(['code' => 'dps01']))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['code']]]);
});

it('rejects an invalid timezone', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/outlets', outletPayload(['timezone' => 'Bali/Denpasar']))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['timezone']]]);
});

it('forbids non-admins from creating outlets', function (Role $role) {
    actingAsRole($role);

    $this->postJson('/api/v1/outlets', outletPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
})->with([Role::StoreHead, Role::Supervisor, Role::Cashier]);

it('lets an admin update and deactivate an outlet', function () {
    $outlet = Outlet::factory()->create(['name' => 'Lama']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/outlets/{$outlet->id}", ['name' => 'Baru', 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.name', 'Baru')
        ->assertJsonPath('data.is_active', false);

    expect($outlet->fresh()->code)->toBe($outlet->code);
});

it('allows an outlet to keep its own code on update', function () {
    $outlet = Outlet::factory()->create(['code' => 'DPS01']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/outlets/{$outlet->id}", ['code' => 'DPS01'])
        ->assertOk();
});

it('forbids non-admins from updating outlets, even their own', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::StoreHead, $outlet);

    $this->patchJson("/api/v1/outlets/{$outlet->id}", ['name' => 'Baru'])
        ->assertForbidden();
});

it('lets a non-admin view their own outlet', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::StoreHead, $outlet);

    $this->getJson("/api/v1/outlets/{$outlet->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $outlet->id);
});

it('forbids a non-admin from viewing another outlet', function () {
    $other = Outlet::factory()->create();
    actingAsRole(Role::StoreHead);

    $this->getJson("/api/v1/outlets/{$other->id}")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('revokes the tokens of every user in an outlet when it is deactivated', function () {
    $outlet = Outlet::factory()->create();
    $cashier = User::factory()->role(Role::Cashier, $outlet)->create();
    $cashier->createToken('kasir');
    $elsewhere = User::factory()->role(Role::Cashier)->create();
    $elsewhere->createToken('kasir');
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/outlets/{$outlet->id}", ['is_active' => false])
        ->assertOk();

    expect($cashier->tokens()->count())->toBe(0)
        ->and($elsewhere->tokens()->count())->toBe(1);
});

it('returns a not found error code for a missing outlet', function () {
    actingAsRole(Role::Admin);

    $this->getJson('/api/v1/outlets/999999')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND')
        ->assertJsonPath('message', 'Resource not found.');
});
