<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\User;

function pinLoginPayload(array $overrides = []): array
{
    return array_merge(['login_code' => '101', 'pin' => '482915'], $overrides);
}

function cashierWithPin(array $attributes = []): User
{
    return User::factory()
        ->role(Role::Cashier)
        ->withLoginPin('101', '482915')
        ->create($attributes);
}

it('logs a cashier in with login code and PIN', function () {
    $user = cashierWithPin();

    $response = $this->postJson('/api/v1/auth/login-pin', pinLoginPayload());

    $response->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.role', 'cashier')
        ->assertJsonMissingPath('data.user.login_pin_hash')
        ->assertJsonMissingPath('data.user.password');

    expect($user->tokens()->count())->toBe(1);
});

it('issues a token that authenticates later requests', function () {
    cashierWithPin();

    $token = $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())->json('data.token');

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
});

it('rejects a wrong PIN', function () {
    cashierWithPin();

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['pin' => '000000']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
});

it('rejects an unknown code with the same error as a wrong PIN', function () {
    cashierWithPin();

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['login_code' => '999']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
});

it('rejects a user who has a code but whose PIN was never set', function () {
    User::factory()->role(Role::Cashier)->create(['login_code' => '101']);

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
});

it('does not accept a supervisor PIN as a login PIN', function () {
    User::factory()->role(Role::Supervisor)->withPin('1234')->create(['username' => 'spv01']);

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['login_code' => 'spv01', 'pin' => '1234']))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['login_code']]]);
});

it('rejects an inactive cashier only after the PIN is correct', function () {
    cashierWithPin(['is_active' => false]);

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['pin' => '000000']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'USER_INACTIVE');
});

it('rejects a cashier whose outlet is inactive', function () {
    $outlet = Outlet::factory()->inactive()->create();
    User::factory()->role(Role::Cashier, $outlet)->withLoginPin('101', '482915')->create();

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_INACTIVE');
});

it('validates the payload shape', function (array $payload, string $field) {
    $this->postJson('/api/v1/auth/login-pin', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['errors' => [$field]]]);
})->with([
    'missing code' => [['pin' => '482915'], 'login_code'],
    'missing pin' => [['login_code' => '101'], 'pin'],
    'short pin' => [['login_code' => '101', 'pin' => '1234'], 'pin'],
    'non numeric pin' => [['login_code' => '101', 'pin' => 'abcdef'], 'pin'],
]);

it('locks the account after five wrong PINs, even with the correct PIN', function () {
    cashierWithPin();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['pin' => '000000']))
            ->assertUnauthorized();
    }

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'LOGIN_PIN_LOCKED');
});

it('locks an unknown code the same way, so codes cannot be probed', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['login_code' => '999']))
            ->assertUnauthorized();
    }

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['login_code' => '999']))
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'LOGIN_PIN_LOCKED');
});

it('clears the failure counter after a successful login', function () {
    cashierWithPin();

    foreach (range(1, 4) as $attempt) {
        $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['pin' => '000000']))
            ->assertUnauthorized();
    }
    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())->assertOk();

    // 4 gagal lagi baru boleh, karena hitungan sebelumnya sudah dibersihkan.
    foreach (range(1, 4) as $attempt) {
        $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['pin' => '000000']))
            ->assertUnauthorized();
    }
});

it('audits a PIN login with the user and device', function () {
    $user = cashierWithPin();

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['device_name' => 'PC-Kasir']))->assertOk();

    $log = AuditLog::where('action', 'auth.login')->sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->payload)->toEqual(['device_name' => 'PC-Kasir']);
});

it('audits failed PIN logins by code and reason, never the PIN', function () {
    cashierWithPin();

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['pin' => '000000']))->assertUnauthorized();

    $log = AuditLog::where('action', 'auth.login_failed')->sole();
    expect($log->user_id)->toBeNull()
        ->and($log->payload)->toEqual(['login_code' => '101', 'reason' => 'wrong_credentials'])
        ->and(json_encode(AuditLog::all()->pluck('payload')))->not->toContain('000000');
});

it('audits an inactive cashier and a locked code with their reasons', function () {
    cashierWithPin(['is_active' => false]);

    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())->assertForbidden();
    expect(AuditLog::where('action', 'auth.login_failed')->latest('id')->first()->payload)
        ->toEqual(['login_code' => '101', 'reason' => 'inactive']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login-pin', pinLoginPayload(['pin' => '000000']))->assertUnauthorized();
    }
    $this->postJson('/api/v1/auth/login-pin', pinLoginPayload())->assertTooManyRequests();

    expect(AuditLog::where('action', 'auth.login_failed')->latest('id')->first()->payload)
        ->toEqual(['login_code' => '101', 'reason' => 'locked']);
});
