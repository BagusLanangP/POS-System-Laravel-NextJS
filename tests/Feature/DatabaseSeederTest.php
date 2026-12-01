<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\Product;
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

it('seeds demo master data that a cashier can scan', function () {
    $this->seed();

    expect(Category::whereNull('parent_id')->count())->toBe(2)
        ->and(Category::whereNotNull('parent_id')->count())->toBeGreaterThanOrEqual(2)
        ->and(Product::count())->toBe(8);

    $token = $this->postJson('/api/v1/auth/login', ['username' => 'kasir', 'password' => 'password'])
        ->json('data.token');

    $this->withToken($token)
        ->getJson('/api/v1/products/lookup?barcode=8996001600146')
        ->assertOk()
        ->assertJsonPath('data.price', 5000);

    // Satu produk sengaja tanpa harga, untuk mencoba PRICE_NOT_SET dan ?missing=1.
    $this->withToken($token)
        ->getJson('/api/v1/products/lookup?barcode=8992222000017')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'PRICE_NOT_SET');
});
