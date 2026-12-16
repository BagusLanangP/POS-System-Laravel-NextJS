<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

function cashierPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Kasir Satu',
        'username' => 'kasir01',
        'password' => 'rahasia123',
        'role' => 'cashier',
        'outlet_id' => Outlet::factory()->create()->id,
        'login_code' => '101',
        'login_pin' => '482915',
    ], $overrides);
}

it('creates a cashier with a login code and hashed login PIN', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', cashierPayload())
        ->assertCreated()
        ->assertJsonPath('data.login_code', '101')
        ->assertJsonPath('data.has_login_pin', true)
        ->assertJsonMissingPath('data.login_pin')
        ->assertJsonMissingPath('data.login_pin_hash');

    $user = User::where('username', 'kasir01')->firstOrFail();
    expect(Hash::check('482915', $user->login_pin_hash))->toBeTrue()
        ->and($user->pin_hash)->toBeNull();
});

it('still creates a cashier without PIN login', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', cashierPayload(['login_code' => null, 'login_pin' => null]))
        ->assertCreated()
        ->assertJsonPath('data.login_code', null)
        ->assertJsonPath('data.has_login_pin', false);
});

it('requires code and PIN together', function (array $overrides, string $field) {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', cashierPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => [$field]]]);
})->with([
    'code without PIN' => [['login_pin' => null], 'login_pin'],
    'PIN without code' => [['login_code' => null], 'login_code'],
]);

it('rejects a malformed code or PIN', function (array $overrides, string $field) {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', cashierPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => [$field]]]);
})->with([
    'letters in code' => [['login_code' => 'K01'], 'login_code'],
    'code too short' => [['login_code' => '12'], 'login_code'],
    'code too long' => [['login_code' => '123456789'], 'login_code'],
    'PIN too short' => [['login_pin' => '1234'], 'login_pin'],
    'PIN not numeric' => [['login_pin' => 'abcdef'], 'login_pin'],
]);

it('rejects a duplicate login code', function () {
    User::factory()->role(Role::Cashier)->withLoginPin('101', '482915')->create();
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', cashierPayload())
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['login_code']]]);
});

it('rejects a login code for roles other than cashier', function (string $role) {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/users', cashierPayload([
        'role' => $role,
        'outlet_id' => $role === 'admin' ? null : Outlet::factory()->create()->id,
    ]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['login_code']]]);
})->with(['admin', 'store_head', 'supervisor']);

it('lets an admin reset the login PIN while keeping the code', function () {
    $user = User::factory()->role(Role::Cashier)->withLoginPin('101', '482915')->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['login_pin' => '135790'])
        ->assertOk()
        ->assertJsonPath('data.login_code', '101');

    expect(Hash::check('135790', $user->fresh()->login_pin_hash))->toBeTrue();
});

it('keeps the code and PIN when a cashier is updated without them', function () {
    $user = User::factory()->role(Role::Cashier)->withLoginPin('101', '482915')->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['name' => 'Nama Baru'])
        ->assertOk()
        ->assertJsonPath('data.login_code', '101')
        ->assertJsonPath('data.has_login_pin', true);
});

it('removes PIN login when the code is cleared', function () {
    $user = User::factory()->role(Role::Cashier)->withLoginPin('101', '482915')->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['login_code' => null])
        ->assertOk()
        ->assertJsonPath('data.login_code', null)
        ->assertJsonPath('data.has_login_pin', false);

    expect($user->fresh()->login_pin_hash)->toBeNull();
});

it('lets a cashier without PIN login get one later', function () {
    $user = User::factory()->role(Role::Cashier)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['login_code' => '101'])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['login_pin']]]);

    $this->patchJson("/api/v1/users/{$user->id}", ['login_code' => '101', 'login_pin' => '482915'])
        ->assertOk()
        ->assertJsonPath('data.has_login_pin', true);
});

it('clears the login code and PIN when a cashier is promoted', function () {
    $user = User::factory()->role(Role::Cashier)->withLoginPin('101', '482915')->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['role' => 'supervisor', 'pin' => '1234'])
        ->assertOk()
        ->assertJsonPath('data.login_code', null)
        ->assertJsonPath('data.has_login_pin', false);

    $fresh = $user->fresh();
    expect($fresh->login_code)->toBeNull()
        ->and($fresh->login_pin_hash)->toBeNull();
});

it('audits the login code change and PIN reset without storing the PIN', function () {
    $user = User::factory()->role(Role::Cashier)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['login_code' => '101', 'login_pin' => '482915'])
        ->assertOk();

    $updated = AuditLog::where('action', 'user.updated')->sole();
    expect($updated->payload)->toEqual([
        'old' => ['login_code' => null],
        'new' => ['login_code' => '101'],
    ]);

    AuditLog::where('action', 'user.login_pin_reset')->sole();
    expect(json_encode(AuditLog::all()->pluck('payload')))->not->toContain('482915');
});

it('deactivates a user from the list action and blocks the next login', function () {
    $user = User::factory()->role(Role::Cashier)->withLoginPin('101', '482915')->create();
    $user->createToken('kasir');
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['is_active' => false])->assertOk();

    expect($user->tokens()->count())->toBe(0);

    $this->postJson('/api/v1/auth/login-pin', ['login_code' => '101', 'pin' => '482915'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'USER_INACTIVE');
});
