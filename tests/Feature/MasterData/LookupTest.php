<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;

it('returns the product and the price at the cashier outlet for a scanned barcode', function () {
    $outlet = Outlet::factory()->create();
    $other = Outlet::factory()->create();
    $product = Product::factory()
        ->withBarcode('8996001600146')
        ->pricedAt($outlet, 5000)
        ->pricedAt($other, 6000)
        ->create(['sku' => 'MNM-0001', 'name' => 'Teh Botol 350ml']);
    actingAsRole(Role::Cashier, $outlet);

    $this->getJson('/api/v1/products/lookup?barcode=8996001600146')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                'product_id' => $product->id,
                'sku' => 'MNM-0001',
                'name' => 'Teh Botol 350ml',
                'unit' => 'pcs',
                'barcode' => '8996001600146',
                'outlet_id' => $outlet->id,
                'price' => 5000,
                'stock' => 0,
                'promo' => null,
            ],
            'meta' => null,
            'message' => 'Success',
        ]);
});

it('looks up a product picked manually by id, without a barcode', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->withBarcode('111')->pricedAt($outlet, 5000)->create();
    actingAsRole(Role::Cashier, $outlet);

    $this->getJson("/api/v1/products/lookup?product_id={$product->id}")
        ->assertOk()
        ->assertJsonPath('data.product_id', $product->id)
        ->assertJsonPath('data.barcode', null)
        ->assertJsonPath('data.price', 5000);
});

it('returns domain errors for products that cannot be sold', function (string $query, int $status, string $code) {
    $outlet = Outlet::factory()->create();
    Product::factory()->withBarcode('NOPRICE')->create();
    Product::factory()->inactive()->withBarcode('INACTIVE')->pricedAt($outlet, 5000)->create();
    Product::factory()->inactive()->withBarcode('INACTIVENOPRICE')->create();
    actingAsRole(Role::Cashier, $outlet);

    $this->getJson("/api/v1/products/lookup?{$query}")
        ->assertStatus($status)
        ->assertJsonPath('error.code', $code);
})->with([
    'unknown barcode' => ['barcode=0000000000000', 404, 'BARCODE_NOT_FOUND'],
    'unknown product id' => ['product_id=999999', 404, 'PRODUCT_NOT_FOUND'],
    'no price at this outlet' => ['barcode=NOPRICE', 422, 'PRICE_NOT_SET'],
    'inactive product' => ['barcode=INACTIVE', 422, 'PRODUCT_INACTIVE'],
    'inactive wins over missing price' => ['barcode=INACTIVENOPRICE', 422, 'PRODUCT_INACTIVE'],
]);

it('does not use a price from another outlet', function () {
    $outlet = Outlet::factory()->create();
    Product::factory()->withBarcode('111')->pricedAt(Outlet::factory()->create(), 6000)->create();
    actingAsRole(Role::Cashier, $outlet);

    $this->getJson('/api/v1/products/lookup?barcode=111')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'PRICE_NOT_SET');
});

it('requires exactly one of barcode or product_id', function (string $query) {
    actingAsRole(Role::Cashier);

    $this->getJson("/api/v1/products/lookup{$query}")->assertUnprocessable();
})->with(['', '?barcode=111&product_id=1']);

it('requires an admin to choose an outlet', function () {
    $outlet = Outlet::factory()->create();
    Product::factory()->withBarcode('111')->pricedAt($outlet, 5000)->create();
    actingAsRole(Role::Admin);

    $this->getJson('/api/v1/products/lookup?barcode=111')
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['outlet_id']]]);

    $this->getJson("/api/v1/products/lookup?barcode=111&outlet_id={$outlet->id}")
        ->assertOk()
        ->assertJsonPath('data.price', 5000);
});

it('blocks a cashier from looking up prices at another outlet', function () {
    $other = Outlet::factory()->create();
    actingAsRole(Role::Cashier);

    $this->getJson("/api/v1/products/lookup?barcode=111&outlet_id={$other->id}")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('returns the outlet stock and still sells products with zero or negative stock', function () {
    $outlet = Outlet::factory()->create();
    $other = Outlet::factory()->create();
    $p1 = Product::factory()->withBarcode('P1')->pricedAt($outlet, 5000)->create();
    $p2 = Product::factory()->withBarcode('P2')->pricedAt($outlet, 3000)->create();
    StockBalance::factory()->for($outlet)->for($p1)->state(['qty' => -2, 'avg_cost' => 4000])->create();
    StockBalance::factory()->for($other)->for($p2)->state(['qty' => 50, 'avg_cost' => 2000])->create();
    actingAsRole(Role::Cashier, $outlet);

    $this->getJson('/api/v1/products/lookup?barcode=P1')
        ->assertOk()
        ->assertJsonPath('data.price', 5000)
        ->assertJsonPath('data.stock', -2)
        ->assertJsonMissingPath('data.avg_cost')
        ->assertJsonMissingPath('data.unit_cost');

    $this->getJson("/api/v1/products/lookup?product_id={$p2->id}")
        ->assertOk()
        ->assertJsonPath('data.price', 3000)
        ->assertJsonPath('data.stock', 0)
        ->assertJsonMissingPath('data.avg_cost')
        ->assertJsonMissingPath('data.unit_cost');
});
