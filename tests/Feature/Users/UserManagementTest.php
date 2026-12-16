<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

function userPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Kasir Satu',
        'username' => 'kasir01',
        'password' => 'rahasia123',
        'role' => 'cashier',
    ], $overrides);
}

it('lets an admin create a cashier that can log in', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload(['outlet_id' => $outlet->id]))
        ->assertCreated()
        ->assertJsonPath('data.username', 'kasir01')
        ->assertJsonPath('data.role', 'cashier')
        ->assertJsonPath('data.outlet.id', $outlet->id)
        ->assertJsonMissingPath('data.password');

    $user = User::where('username', 'kasir01')->firstOrFail();
    expect(Hash::check('rahasia123', $user->password))->toBeTrue();
});

it('requires an outlet for non-admin roles', function (string $role) {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload(['role' => $role]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['outlet_id']]]);
})->with(['store_head', 'supervisor', 'cashier']);

it('rejects an outlet for an admin user', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload(['role' => 'admin', 'outlet_id' => $outlet->id]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['outlet_id']]]);
});

it('rejects an unknown role', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload(['role' => 'janitor']))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['role']]]);
});

it('rejects a duplicate username', function () {
    User::factory()->role(Role::Cashier)->create(['username' => 'kasir01']);
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload(['outlet_id' => Outlet::factory()->create()->id]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['username']]]);
});

it('hashes the PIN of a supervisor and never returns it', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload([
        'username' => 'spv01',
        'role' => 'supervisor',
        'outlet_id' => $outlet->id,
        'pin' => '123456',
    ]))
        ->assertCreated()
        ->assertJsonMissingPath('data.pin')
        ->assertJsonMissingPath('data.pin_hash')
        ->assertJsonPath('data.has_pin', true);

    $user = User::where('username', 'spv01')->firstOrFail();
    expect(Hash::check('123456', $user->pin_hash))->toBeTrue();
});

it('rejects a PIN for a role that cannot approve voids', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload([
        'outlet_id' => Outlet::factory()->create()->id,
        'pin' => '123456',
    ]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['pin']]]);
});

it('rejects a non-numeric PIN', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload([
        'role' => 'supervisor',
        'outlet_id' => Outlet::factory()->create()->id,
        'pin' => '12ab',
    ]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['pin']]]);
});

it('forbids non-admins from managing users', function (Role $role) {
    $outlet = Outlet::factory()->create();
    $target = User::factory()->role(Role::Cashier, $outlet)->create();
    actingAsRole($role, $outlet);

    $this->getJson('/api/v1/users')->assertForbidden();
    $this->getJson("/api/v1/users/{$target->id}")->assertForbidden();
    $this->postJson('/api/v1/users', userPayload(['outlet_id' => $outlet->id]))->assertForbidden();
    $this->patchJson("/api/v1/users/{$target->id}", ['name' => 'X'])->assertForbidden();
})->with([Role::StoreHead, Role::Supervisor, Role::Cashier]);

it('lets an admin list users filtered by outlet', function () {
    $outlet = Outlet::factory()->create();
    User::factory()->count(2)->role(Role::Cashier, $outlet)->create();
    User::factory()->role(Role::Cashier)->create();
    actingAsRole(Role::Admin);

    $this->getJson("/api/v1/users?outlet_id={$outlet->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);
});

it('lets an admin update a user without changing the password', function () {
    $user = User::factory()->role(Role::Cashier)->create(['password' => 'lama12345']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['name' => 'Nama Baru'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Nama Baru');

    expect(Hash::check('lama12345', $user->fresh()->password))->toBeTrue();
});

it('lets an admin reset a user password', function () {
    $user = User::factory()->role(Role::Cashier)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['password' => 'baru12345'])
        ->assertOk();

    expect(Hash::check('baru12345', $user->fresh()->password))->toBeTrue();
});

it('clears the outlet when a user is promoted to admin', function () {
    $user = User::factory()->role(Role::StoreHead)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['role' => 'admin'])
        ->assertOk()
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonPath('data.outlet', null);
});

it('requires an outlet when an admin is demoted to a store role', function () {
    $user = User::factory()->role(Role::Admin)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['role' => 'cashier'])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['outlet_id']]]);
});

it('clears the PIN when a supervisor becomes a cashier', function () {
    $user = User::factory()->role(Role::Supervisor)->withPin('123456')->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['role' => 'cashier'])
        ->assertOk()
        ->assertJsonPath('data.has_pin', false);

    expect($user->fresh()->pin_hash)->toBeNull();
});

it('revokes all tokens when a user is deactivated', function () {
    $user = User::factory()->role(Role::Cashier)->create();
    $user->createToken('kasir');
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($user->tokens()->count())->toBe(0);
});

it('prevents an admin from deactivating or demoting themselves', function (array $payload) {
    $admin = actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$admin->id}", $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CANNOT_MODIFY_SELF');

    expect($admin->fresh()->is_active)->toBeTrue()
        ->and($admin->fresh()->role)->toBe(Role::Admin);
})->with([
    'deactivate' => [['is_active' => false]],
    'demote' => [['role' => 'store_head', 'outlet_id' => null]],
]);

it('requires a PIN for roles that approve voids', function (string $role) {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', userPayload([
        'role' => $role,
        'outlet_id' => Outlet::factory()->create()->id,
    ]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['pin']]]);
})->with(['store_head', 'supervisor']);

it('requires a PIN when a cashier is promoted to supervisor', function () {
    $user = User::factory()->role(Role::Cashier)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['role' => 'supervisor'])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['pin']]]);

    $this->patchJson("/api/v1/users/{$user->id}", ['role' => 'supervisor', 'pin' => '654321'])
        ->assertOk()
        ->assertJsonPath('data.has_pin', true);
});

it('keeps the existing PIN when a supervisor is updated without one', function () {
    $user = User::factory()->role(Role::Supervisor)->withPin('123456')->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['name' => 'Nama Baru'])
        ->assertOk()
        ->assertJsonPath('data.has_pin', true);
});
