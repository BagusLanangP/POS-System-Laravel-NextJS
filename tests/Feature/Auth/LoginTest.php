<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;

function loginPayload(array $overrides = []): array
{
    return array_merge(['username' => 'kasir01', 'password' => 'rahasia123'], $overrides);
}

it('logs in with valid credentials and returns a bearer token', function () {
    $user = User::factory()->role(Role::Cashier)->create([
        'username' => 'kasir01',
        'password' => 'rahasia123',
    ]);

    $response = $this->postJson('/api/v1/auth/login', loginPayload());

    $response->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.username', 'kasir01')
        ->assertJsonPath('data.user.role', 'cashier')
        ->assertJsonPath('data.user.outlet.id', $user->outlet_id)
        ->assertJsonMissingPath('data.user.password')
        ->assertJsonMissingPath('data.user.pin_hash');

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
    expect($user->tokens()->count())->toBe(1);
});

it('issues a token that authenticates later requests', function () {
    User::factory()->role(Role::Cashier)->create([
        'username' => 'kasir01',
        'password' => 'rahasia123',
    ]);

    $token = $this->postJson('/api/v1/auth/login', loginPayload())->json('data.token');

    $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.username', 'kasir01');
});

it('rejects a wrong password', function () {
    User::factory()->role(Role::Cashier)->create([
        'username' => 'kasir01',
        'password' => 'rahasia123',
    ]);

    $this->postJson('/api/v1/auth/login', loginPayload(['password' => 'salah']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS')
        ->assertJsonPath('data', null);
});

it('rejects an unknown username with the same error as a wrong password', function () {
    $this->postJson('/api/v1/auth/login', loginPayload(['username' => 'tidakada']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
});

it('rejects an inactive user', function () {
    User::factory()->role(Role::Cashier)->inactive()->create([
        'username' => 'kasir01',
        'password' => 'rahasia123',
    ]);

    $this->postJson('/api/v1/auth/login', loginPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'USER_INACTIVE');
});

it('rejects a user whose outlet is inactive', function () {
    $outlet = Outlet::factory()->inactive()->create();
    User::factory()->role(Role::Cashier, $outlet)->create([
        'username' => 'kasir01',
        'password' => 'rahasia123',
    ]);

    $this->postJson('/api/v1/auth/login', loginPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_INACTIVE');
});

it('lets an admin without an outlet log in', function () {
    User::factory()->role(Role::Admin)->create([
        'username' => 'admin',
        'password' => 'rahasia123',
    ]);

    $this->postJson('/api/v1/auth/login', loginPayload(['username' => 'admin']))
        ->assertOk()
        ->assertJsonPath('data.user.role', 'admin')
        ->assertJsonPath('data.user.outlet', null);
});

it('validates the login payload', function () {
    $this->postJson('/api/v1/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['errors' => ['username', 'password']]]);
});

it('throttles repeated login attempts for the same username', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', loginPayload(['password' => 'salah']))
            ->assertUnauthorized();
    }

    $this->postJson('/api/v1/auth/login', loginPayload(['password' => 'salah']))
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS');
});
