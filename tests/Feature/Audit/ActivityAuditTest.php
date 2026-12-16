<?php

use App\DTOs\LoginData;
use App\Enums\Role;
use App\Exceptions\InvalidCredentialsException;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Services\AuthService;

function lastAudit(string $action): AuditLog
{
    return AuditLog::query()->where('action', $action)->latest('id')->firstOrFail();
}

it('records product.created with a snapshot and the actor', function () {
    $admin = actingAsRole(Role::Admin);
    $category = Category::factory()->create();

    $id = $this->postJson('/api/v1/products', [
        'sku' => 'MNM-0001', 'name' => 'Teh Botol', 'category_id' => $category->id, 'unit' => 'pcs',
        'barcodes' => [['barcode' => '8991111']],
    ])->assertCreated()->json('data.id');

    $log = lastAudit('product.created');

    expect($log->user_id)->toBe($admin->id)
        ->and($log->subject_type)->toBe('product')
        ->and($log->subject_id)->toBe($id)
        ->and($log->payload)->toMatchArray(['sku' => 'MNM-0001', 'name' => 'Teh Botol', 'unit' => 'pcs', 'category_id' => $category->id])
        ->and($log->payload['barcodes'])->toBe(['8991111']);
});

it('records product.updated with only changed fields', function () {
    $product = Product::factory()->create(['name' => 'Lama', 'unit' => 'pcs']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'Baru', 'unit' => 'pcs'])->assertOk();

    expect(lastAudit('product.updated')->payload)->toEqual([
        'old' => ['name' => 'Lama'],
        'new' => ['name' => 'Baru'],
    ]);
});

it('does not record product.updated when nothing changed', function () {
    $product = Product::factory()->create(['name' => 'Sama']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'Sama'])->assertOk();

    expect(AuditLog::query()->where('action', 'product.updated')->exists())->toBeFalse();
});

it('records category.created, updated and deleted', function () {
    actingAsRole(Role::Admin);

    $id = $this->postJson('/api/v1/categories', ['name' => 'Minuman'])->assertCreated()->json('data.id');
    expect(lastAudit('category.created')->payload)->toMatchArray(['name' => 'Minuman', 'parent_id' => null]);

    $this->patchJson("/api/v1/categories/{$id}", ['name' => 'Minuman Dingin'])->assertOk();
    expect(lastAudit('category.updated')->payload)->toEqual([
        'old' => ['name' => 'Minuman'],
        'new' => ['name' => 'Minuman Dingin'],
    ]);

    $this->deleteJson("/api/v1/categories/{$id}")->assertOk();
    $log = lastAudit('category.deleted');
    expect($log->subject_id)->toBe($id)->and($log->payload)->toMatchArray(['name' => 'Minuman Dingin']);
});

it('records barcode.added, primary_changed and deleted', function () {
    $product = Product::factory()->create();
    actingAsRole(Role::Admin);

    $first = $this->postJson("/api/v1/products/{$product->id}/barcodes", ['barcode' => '111'])
        ->assertCreated()->json('data.id');
    $second = $this->postJson("/api/v1/products/{$product->id}/barcodes", ['barcode' => '222'])
        ->assertCreated()->json('data.id');

    expect(AuditLog::query()->where('action', 'barcode.added')->count())->toBe(2)
        ->and(lastAudit('barcode.added')->payload)->toMatchArray(['product_id' => $product->id, 'barcode' => '222', 'is_primary' => false]);

    $this->patchJson("/api/v1/barcodes/{$second}", ['is_primary' => true])->assertOk();
    expect(lastAudit('barcode.primary_changed')->payload)->toMatchArray(['product_id' => $product->id, 'barcode' => '222']);

    $this->deleteJson("/api/v1/barcodes/{$first}")->assertOk();
    $log = lastAudit('barcode.deleted');
    expect($log->subject_type)->toBe('product_barcode')->and($log->payload)->toMatchArray(['barcode' => '111']);
});

it('records outlet.created and outlet.updated', function () {
    actingAsRole(Role::Admin);

    $id = $this->postJson('/api/v1/outlets', [
        'code' => 'DPS09', 'name' => 'Gerai 9', 'timezone' => 'Asia/Makassar',
    ])->assertCreated()->json('data.id');
    expect(lastAudit('outlet.created')->payload)->toMatchArray(['code' => 'DPS09', 'name' => 'Gerai 9']);

    $this->patchJson("/api/v1/outlets/{$id}", ['name' => 'Gerai Sembilan'])->assertOk();
    expect(lastAudit('outlet.updated')->payload)->toEqual([
        'old' => ['name' => 'Gerai 9'],
        'new' => ['name' => 'Gerai Sembilan'],
    ]);
});

it('records auth.login and auth.logout with the user', function () {
    $user = User::factory()->role(Role::Cashier)->create(['username' => 'kasir01', 'password' => 'rahasia123']);

    $token = $this->postJson('/api/v1/auth/login', ['username' => 'kasir01', 'password' => 'rahasia123', 'device_name' => 'PC-Kasir'])
        ->assertOk()->json('data.token');

    $login = lastAudit('auth.login');
    expect($login->user_id)->toBe($user->id)->and($login->payload)->toMatchArray(['device_name' => 'PC-Kasir']);

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

    expect(lastAudit('auth.logout')->user_id)->toBe($user->id);
});

it('records auth.login_failed with null user', function () {
    User::factory()->role(Role::Cashier)->create(['username' => 'kasir01', 'password' => 'rahasia123']);

    $this->postJson('/api/v1/auth/login', ['username' => 'kasir01', 'password' => 'salah-banget'])
        ->assertUnauthorized();

    $log = lastAudit('auth.login_failed');

    expect($log->user_id)->toBeNull()
        ->and($log->payload)->toEqual(['username' => 'kasir01', 'reason' => 'wrong_credentials']);
});

it('truncates a very long attempted username to 50 characters', function () {
    // Request login membatasi 50 karakter; service tetap memotong sebagai pengaman.
    expect(fn () => app(AuthService::class)->login(new LoginData(str_repeat('a', 80), 'salah-banget', 'pos')))
        ->toThrow(InvalidCredentialsException::class);

    expect(lastAudit('auth.login_failed')->payload['username'])->toBe(str_repeat('a', 50));
});

it('records auth.login_failed for an inactive user with the reason', function () {
    User::factory()->role(Role::Cashier)->inactive()->create(['username' => 'off01', 'password' => 'rahasia123']);

    $this->postJson('/api/v1/auth/login', ['username' => 'off01', 'password' => 'rahasia123'])->assertForbidden();

    expect(lastAudit('auth.login_failed')->payload)->toMatchArray(['username' => 'off01', 'reason' => 'inactive']);
});

it('records auth.login_failed for an inactive outlet with the reason', function () {
    User::factory()->role(Role::Cashier, Outlet::factory()->inactive()->create())
        ->create(['username' => 'off02', 'password' => 'rahasia123']);

    $this->postJson('/api/v1/auth/login', ['username' => 'off02', 'password' => 'rahasia123'])->assertForbidden();

    expect(lastAudit('auth.login_failed')->payload)->toMatchArray(['reason' => 'outlet_inactive']);
});

it('never stores a password in any auth audit row', function () {
    User::factory()->role(Role::Cashier)->create(['username' => 'kasir01', 'password' => 'rahasia123']);

    $this->postJson('/api/v1/auth/login', ['username' => 'kasir01', 'password' => 'salah-rahasia-xyz'])->assertUnauthorized();
    $this->postJson('/api/v1/auth/login', ['username' => 'kasir01', 'password' => 'rahasia123'])->assertOk();

    $all = AuditLog::query()->where('action', 'like', 'auth.%')->get()->map(fn ($l) => json_encode($l->payload))->implode('');

    expect($all)->not->toContain('salah-rahasia-xyz')->not->toContain('rahasia123');
});
