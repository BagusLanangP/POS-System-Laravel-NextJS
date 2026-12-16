<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

function ownerPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Pemilik Dua',
        'username' => 'owner02',
        'password' => 'rahasia123',
        'role' => 'owner',
        'pin' => '654321',
    ], $overrides);
}

it('lets an owner do everything an admin can on users', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Owner);

    $this->getJson('/api/v1/users')->assertOk();

    $this->postJson('/api/v1/users', [
        'name' => 'Kasir', 'username' => 'kasir01', 'password' => 'rahasia123',
        'role' => 'cashier', 'outlet_id' => $outlet->id,
    ])->assertCreated();
});

it('treats an owner as global and not tied to an outlet', function () {
    expect(Role::Owner->requiresOutlet())->toBeFalse()
        ->and(User::factory()->role(Role::Owner)->create()->outlet_id)->toBeNull();
});

it('forbids an admin from creating an owner', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', ownerPayload())->assertForbidden();

    expect(User::where('username', 'owner02')->exists())->toBeFalse();
});

it('forbids an admin from promoting someone to owner', function () {
    $cashier = User::factory()->role(Role::Cashier)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$cashier->id}", ['role' => 'owner', 'outlet_id' => null, 'pin' => '654321'])
        ->assertForbidden();

    expect($cashier->fresh()->role)->toBe(Role::Cashier);
});

it('forbids an admin from editing or deactivating an owner', function () {
    $owner = User::factory()->role(Role::Owner)->withPin('123456')->create(['name' => 'Asli']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$owner->id}", ['name' => 'Diubah'])->assertForbidden();
    $this->patchJson("/api/v1/users/{$owner->id}", ['is_active' => false])->assertForbidden();
    $this->patchJson("/api/v1/users/{$owner->id}", ['role' => 'admin'])->assertForbidden();

    expect($owner->fresh())->name->toBe('Asli')->is_active->toBeTrue()->role->toBe(Role::Owner);
});

it('lets an owner create another owner with a pin', function () {
    actingAsRole(Role::Owner);

    $id = $this->postJson('/api/v1/users', ownerPayload())
        ->assertCreated()
        ->assertJsonPath('data.role', 'owner')
        ->json('data.id');

    expect(Hash::check('654321', User::findOrFail($id)->pin_hash))->toBeTrue();
});

it('requires a pin for an owner', function () {
    actingAsRole(Role::Owner);

    $this->postJson('/api/v1/users', ownerPayload(['pin' => null]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['pin']]]);
});

it('keeps the owner pin when the owner is updated', function () {
    $other = User::factory()->role(Role::Owner)->withPin('123456')->create();
    actingAsRole(Role::Owner);

    $this->patchJson("/api/v1/users/{$other->id}", ['name' => 'Nama Baru'])->assertOk();

    expect(Hash::check('123456', $other->fresh()->pin_hash))->toBeTrue();
});

it('does not let an owner approve a void', function () {
    expect(Role::Owner->canApproveVoid())->toBeFalse();
});
