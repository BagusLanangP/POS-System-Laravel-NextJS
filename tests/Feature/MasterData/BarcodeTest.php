<?php

use App\Enums\Role;
use App\Models\Product;
use App\Models\ProductBarcode;

it('adds a barcode to a product', function () {
    $product = Product::factory()->withBarcode('111')->create();
    actingAsRole(Role::Admin);

    $this->postJson("/api/v1/products/{$product->id}/barcodes", ['barcode' => '222'])
        ->assertCreated()
        ->assertJsonPath('data.barcode', '222')
        ->assertJsonPath('data.is_primary', false);
});

it('makes the first barcode of a product primary automatically', function () {
    $product = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson("/api/v1/products/{$product->id}/barcodes", ['barcode' => '111'])
        ->assertCreated()
        ->assertJsonPath('data.is_primary', true);
});

it('moves the primary flag when a new primary barcode is added', function () {
    $product = Product::factory()->withBarcode('111')->create();
    actingAsRole(Role::Admin);

    $this->postJson("/api/v1/products/{$product->id}/barcodes", ['barcode' => '222', 'is_primary' => true])
        ->assertCreated();

    expect(ProductBarcode::where('barcode', '111')->value('is_primary'))->toBeFalse()
        ->and(ProductBarcode::where('barcode', '222')->value('is_primary'))->toBeTrue();
});

it('rejects a barcode already used by another product', function () {
    Product::factory()->withBarcode('111')->create(['sku' => 'LAMA-01', 'name' => 'Produk Lama']);
    $product = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson("/api/v1/products/{$product->id}/barcodes", ['barcode' => '111'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'BARCODE_TAKEN')
        ->assertJsonPath('message', 'Barcode 111 sudah dipakai produk LAMA-01 Produk Lama.');
});

it('switches the primary barcode', function () {
    $product = Product::factory()->withBarcode('111')->create();
    $second = ProductBarcode::factory()->create(['product_id' => $product->id, 'barcode' => '222']);
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/barcodes/{$second->id}", ['is_primary' => true])
        ->assertOk()
        ->assertJsonPath('data.is_primary', true);

    expect(ProductBarcode::where('barcode', '111')->value('is_primary'))->toBeFalse();
});

it('only accepts setting a barcode as primary', function () {
    $barcode = ProductBarcode::factory()->primary()->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/barcodes/{$barcode->id}", ['is_primary' => false])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['is_primary']]]);
});

it('promotes the oldest remaining barcode when the primary is deleted', function () {
    $product = Product::factory()->withBarcode('111')->create();
    ProductBarcode::factory()->create(['product_id' => $product->id, 'barcode' => '222']);
    ProductBarcode::factory()->create(['product_id' => $product->id, 'barcode' => '333']);
    $primary = ProductBarcode::where('barcode', '111')->sole();
    actingAsRole(Role::Admin);

    $this->deleteJson("/api/v1/barcodes/{$primary->id}")->assertOk();

    expect(ProductBarcode::where('barcode', '222')->value('is_primary'))->toBeTrue()
        ->and(ProductBarcode::where('barcode', '333')->value('is_primary'))->toBeFalse();
});

it('deletes the last barcode of a product', function () {
    $product = Product::factory()->withBarcode('111')->create();
    actingAsRole(Role::Admin);

    $this->deleteJson('/api/v1/barcodes/'.$product->barcodes()->value('id'))->assertOk();

    expect($product->barcodes()->count())->toBe(0);
});

it('forbids non-admins from managing barcodes', function (Role $role) {
    $product = Product::factory()->withBarcode('111')->create();
    $barcodeId = $product->barcodes()->value('id');
    actingAsRole($role);

    $this->postJson("/api/v1/products/{$product->id}/barcodes", ['barcode' => '222'])->assertForbidden();
    $this->patchJson("/api/v1/barcodes/{$barcodeId}", ['is_primary' => true])->assertForbidden();
    $this->deleteJson("/api/v1/barcodes/{$barcodeId}")->assertForbidden();
})->with([Role::StoreHead, Role::Supervisor, Role::Cashier]);
