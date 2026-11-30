<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;

it('seeds a demo outlet with one user per role that can log in', function () {
    $this->seed();

    expect(Outlet::where('code', 'DPS01')->exists())->toBeTrue();

    foreach (Role::cases() as $role) {
        expect(User::where('role', $role)->count())->toBe(1);
    }

    $this->postJson('/api/v1/auth/login', ['username' => 'kasir', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.user.outlet.code', 'DPS01');
});
