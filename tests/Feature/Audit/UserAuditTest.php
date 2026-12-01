<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\User;

it('records user.created without secrets', function () {
    $outlet = Outlet::factory()->create();
    $admin = actingAsRole(Role::Admin);

    $id = $this->postJson('/api/v1/users', [
        'name' => 'Supervisor Satu',
        'username' => 'spv01',
        'password' => 'rahasia123',
        'role' => 'supervisor',
        'outlet_id' => $outlet->id,
        'pin' => '123456',
    ])->assertCreated()->json('data.id');

    $log = AuditLog::where('action', 'user.created')->sole();

    expect($log->user_id)->toBe($admin->id)
        ->and($log->subject_type)->toBe('user')
        ->and($log->subject_id)->toBe($id)
        ->and($log->ip)->toBe('127.0.0.1')
        ->and($log->payload)->toMatchArray([
            'username' => 'spv01',
            'role' => 'supervisor',
            'outlet_id' => $outlet->id,
        ])
        ->and(json_encode($log->payload))->not->toContain('rahasia123')
        ->not->toContain('123456');
});

it('records user.updated with only the changed fields', function () {
    $user = User::factory()->role(Role::Cashier)->create(['name' => 'Lama']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['name' => 'Baru', 'is_active' => false])
        ->assertOk();

    $log = AuditLog::where('action', 'user.updated')->sole();

    expect($log->payload)->toEqual([
        'old' => ['name' => 'Lama', 'is_active' => true],
        'new' => ['name' => 'Baru', 'is_active' => false],
    ]);
});

it('flags a password reset in user.updated without storing the password', function () {
    $user = User::factory()->role(Role::Cashier)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['password' => 'baru12345'])->assertOk();

    $log = AuditLog::where('action', 'user.updated')->sole();

    expect($log->payload)->toEqual(['old' => [], 'new' => [], 'password_changed' => true]);
});

it('does not record user.updated when nothing changed', function () {
    $user = User::factory()->role(Role::Cashier)->create(['name' => 'Sama']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['name' => 'Sama'])->assertOk();

    expect(AuditLog::where('action', 'user.updated')->count())->toBe(0);
});

it('records user.pin_reset when a PIN is changed', function () {
    $user = User::factory()->role(Role::Supervisor)->withPin('111111')->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/users/{$user->id}", ['pin' => '222222'])->assertOk();

    $log = AuditLog::where('action', 'user.pin_reset')->sole();

    expect($log->subject_id)->toBe($user->id)
        ->and(json_encode($log->payload))->not->toContain('222222');
});
