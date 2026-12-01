<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\Product;

function productPayload(array $overrides = []): array
{
    return array_merge([
        'sku' => 'MNM-0001',
        'name' => 'Teh Botol 350ml',
        'category_id' => Category::factory()->create()->id,
        'unit' => 'pcs',
    ], $overrides);
}

it('lets an admin create a product with barcodes, first one primary by default', function () {
    actingAsRole(Role::Admin);

    $response = $this->postJson('/api/v1/products', productPayload([
        'sku' => 'mnm-0001',
        'barcodes' => [['barcode' => '8996001600146'], ['barcode' => '8996001600153']],
    ]))->assertCreated();

    $response->assertJsonPath('data.sku', 'MNM-0001')
        ->assertJsonPath('data.unit', 'pcs')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.barcodes.0.barcode', '8996001600146')
        ->assertJsonPath('data.barcodes.0.is_primary', true)
        ->assertJsonPath('data.barcodes.1.is_primary', false);
});

it('respects an explicit primary barcode on create', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/products', productPayload([
        'barcodes' => [['barcode' => '111'], ['barcode' => '222', 'is_primary' => true]],
    ]))
        ->assertCreated()
        ->assertJsonPath('data.barcodes.0.barcode', '222')
        ->assertJsonPath('data.barcodes.0.is_primary', true);
});

it('creates a product without barcodes', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/products', productPayload())
        ->assertCreated()
        ->assertJsonCount(0, 'data.barcodes');
});

it('rejects invalid barcode lists on create', function (array $barcodes, string $errorKey) {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/products', productPayload(['barcodes' => $barcodes]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => [$errorKey]]]);
})->with([
    'two primaries' => [[['barcode' => '111', 'is_primary' => true], ['barcode' => '222', 'is_primary' => true]], 'barcodes'],
    'duplicate in request' => [[['barcode' => '111'], ['barcode' => '111']], 'barcodes.1.barcode'],
    'contains a space' => [[['barcode' => '899 600']], 'barcodes.0.barcode'],
]);

it('rejects a taken SKU regardless of case', function () {
    Product::factory()->create(['sku' => 'MNM-0001']);
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/products', productPayload(['sku' => 'mnm-0001']))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'SKU_TAKEN');
});

it('rejects a barcode owned by another product and saves nothing', function () {
    $owner = Product::factory()->withBarcode('8996001600146')->create(['sku' => 'LAMA-01', 'name' => 'Produk Lama']);
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/products', productPayload(['barcodes' => [['barcode' => '8996001600146']]]))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'BARCODE_TAKEN')
        ->assertJsonPath('message', 'Barcode 8996001600146 sudah dipakai produk LAMA-01 Produk Lama.');

    expect(Product::count())->toBe(1);
});

it('validates unit and category', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/products', productPayload(['unit' => 'liter', 'category_id' => 999999]))
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['unit', 'category_id']]]);
});

it('lets an admin update and deactivate a product', function () {
    $product = Product::factory()->create();
    $category = Category::factory()->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/products/{$product->id}", [
        'name' => 'Nama Baru',
        'category_id' => $category->id,
        'unit' => 'box',
        'is_active' => false,
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Nama Baru')
        ->assertJsonPath('data.category.id', $category->id)
        ->assertJsonPath('data.unit', 'box')
        ->assertJsonPath('data.is_active', false);
});

it('refuses to change the SKU but accepts the same SKU', function () {
    $product = Product::factory()->create(['sku' => 'MNM-0001']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/products/{$product->id}", ['sku' => 'MNM-0002'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'SKU_IMMUTABLE');

    $this->patchJson("/api/v1/products/{$product->id}", ['sku' => 'mnm-0001'])->assertOk();
});

it('shows a product with its category and barcodes', function () {
    $product = Product::factory()->withBarcode('8996001600146')->create();
    actingAsRole(Role::Cashier);

    $this->getJson("/api/v1/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data.category.id', $product->category_id)
        ->assertJsonPath('data.barcodes.0.barcode', '8996001600146');
});

it('searches products by name, SKU prefix, or exact barcode', function (string $search) {
    Product::factory()->withBarcode('8996001600146')->create(['sku' => 'MNM-0001', 'name' => 'Teh Botol Sosro']);
    Product::factory()->withBarcode('8886001600146')->create(['sku' => 'SNK-0001', 'name' => 'Keripik Kentang']);
    actingAsRole(Role::Cashier);

    $this->getJson('/api/v1/products?search='.urlencode($search))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', 'MNM-0001');
})->with(['botol', 'TEH', 'mnm-00', '8996001600146']);

it('does not match a barcode by its fragment', function () {
    Product::factory()->withBarcode('8996001600146')->create(['name' => 'Teh Botol']);
    actingAsRole(Role::Cashier);

    $this->getJson('/api/v1/products?search=89960016')->assertOk()->assertJsonCount(0, 'data');
});

it('filters products by category and active flag', function () {
    $category = Category::factory()->create();
    Product::factory()->create(['category_id' => $category->id]);
    Product::factory()->inactive()->create(['category_id' => $category->id]);
    Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->getJson("/api/v1/products?category_id={$category->id}")->assertJsonPath('meta.total', 2);
    $this->getJson("/api/v1/products?category_id={$category->id}&is_active=1")->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/products?is_active=0')->assertJsonPath('meta.total', 1);
});

it('includes the price at the user outlet in the product list', function () {
    $outlet = Outlet::factory()->create();
    $other = Outlet::factory()->create();
    Product::factory()->pricedAt($outlet, 5000)->pricedAt($other, 6000)->create(['sku' => 'A-1']);
    Product::factory()->pricedAt($other, 7000)->create(['sku' => 'B-1']);
    actingAsRole(Role::Cashier, $outlet);

    $data = collect($this->getJson('/api/v1/products')->assertOk()->json('data'))->keyBy('sku');

    expect($data['A-1']['price'])->toBe(5000)
        ->and($data['B-1']['price'])->toBeNull();
});

it('includes prices for an admin only when an outlet is chosen', function () {
    $outlet = Outlet::factory()->create();
    Product::factory()->pricedAt($outlet, 5000)->create();
    actingAsRole(Role::Admin);

    $this->getJson('/api/v1/products')->assertJsonMissingPath('data.0.price');
    $this->getJson("/api/v1/products?outlet_id={$outlet->id}")->assertJsonPath('data.0.price', 5000);
});

it('blocks a non-admin from listing prices of another outlet', function () {
    $other = Outlet::factory()->create();
    actingAsRole(Role::Cashier);

    $this->getJson("/api/v1/products?outlet_id={$other->id}")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('forbids non-admins from creating or updating products', function (Role $role) {
    $product = Product::factory()->create();
    actingAsRole($role);

    $this->postJson('/api/v1/products', productPayload())->assertForbidden();
    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'X'])->assertForbidden();
    $this->getJson('/api/v1/products')->assertOk();
})->with([Role::StoreHead, Role::Supervisor, Role::Cashier]);
