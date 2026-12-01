<?php

use App\Enums\Role;
use App\Models\User;

it('rejects requests without a token', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('returns the authenticated user with their outlet', function () {
    $user = actingAsRole(Role::Supervisor);

    $this->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.role', 'supervisor')
        ->assertJsonPath('data.outlet.code', $user->outlet->code);
});

it('revokes only the current token on logout', function () {
    $user = User::factory()->role(Role::Cashier)->create();
    $current = $user->createToken('kasir-1')->plainTextToken;
    $user->createToken('kasir-2');

    $this->withToken($current)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    expect($user->tokens()->pluck('name')->all())->toBe(['kasir-2']);

    $this->app['auth']->forgetGuards();

    $this->withToken($current)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();
});
