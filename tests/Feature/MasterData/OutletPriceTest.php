<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;

it('lists active products with their price at the outlet, null when missing', function () {
    $outlet = Outlet::factory()->create();
    Product::factory()->pricedAt($outlet, 5000)->create(['sku' => 'A-1']);
    Product::factory()->create(['sku' => 'B-1']);
    Product::factory()->inactive()->pricedAt($outlet, 9000)->create(['sku' => 'C-1']);
    actingAsRole(Role::Supervisor, $outlet);

    $data = collect($this->getJson("/api/v1/outlets/{$outlet->id}/prices")
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->json('data'))->keyBy('sku');

    expect($data['A-1']['price'])->toBe(5000)
        ->and($data['B-1']['price'])->toBeNull()
        ->and($data->has('C-1'))->toBeFalse();
});

it('lists only products without a price when missing=1', function () {
    $outlet = Outlet::factory()->create();
    Product::factory()->pricedAt($outlet, 5000)->create();
    Product::factory()->create(['sku' => 'B-1']);
    actingAsRole(Role::Admin);

    $this->getJson("/api/v1/outlets/{$outlet->id}/prices?missing=1")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', 'B-1');
});

it('bulk upserts prices and reports what changed', function () {
    $outlet = Outlet::factory()->create();
    $existing = Product::factory()->pricedAt($outlet, 5000)->create();
    $unchanged = Product::factory()->pricedAt($outlet, 3000)->create();
    $new = Product::factory()->create();
    actingAsRole(Role::StoreHead, $outlet);

    $this->putJson("/api/v1/outlets/{$outlet->id}/prices", ['prices' => [
        ['product_id' => $existing->id, 'price' => 5500],
        ['product_id' => $unchanged->id, 'price' => 3000],
        ['product_id' => $new->id, 'price' => 12000],
    ]])
        ->assertOk()
        ->assertJsonPath('data.summary', ['created' => 1, 'updated' => 1, 'unchanged' => 1])
        ->assertJsonCount(3, 'data.prices');

    expect(OutletPrice::where('outlet_id', $outlet->id)->pluck('price', 'product_id')->all())
        ->toEqual([$existing->id => 5500, $unchanged->id => 3000, $new->id => 12000]);
});

it('records price.updated with old and new prices for changed rows only', function () {
    $outlet = Outlet::factory()->create();
    $existing = Product::factory()->pricedAt($outlet, 5000)->create();
    $unchanged = Product::factory()->pricedAt($outlet, 3000)->create();
    $new = Product::factory()->create();
    $admin = actingAsRole(Role::Admin);

    $this->putJson("/api/v1/outlets/{$outlet->id}/prices", ['prices' => [
        ['product_id' => $existing->id, 'price' => 5500],
        ['product_id' => $unchanged->id, 'price' => 3000],
        ['product_id' => $new->id, 'price' => 12000],
    ]])->assertOk();

    $logs = AuditLog::where('action', 'price.updated')->orderBy('subject_id')->get();

    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('subject_type')->unique()->all())->toBe(['product'])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$admin->id])
        ->and($logs->firstWhere('subject_id', $existing->id)->payload)
        ->toEqual(['outlet_id' => $outlet->id, 'product_id' => $existing->id, 'old_price' => 5000, 'new_price' => 5500])
        ->and($logs->firstWhere('subject_id', $new->id)->payload)
        ->toEqual(['outlet_id' => $outlet->id, 'product_id' => $new->id, 'old_price' => null, 'new_price' => 12000]);
});

it('saves nothing when one row is invalid', function (array $badRow, string $errorKey) {
    $outlet = Outlet::factory()->create();
    $good = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->putJson("/api/v1/outlets/{$outlet->id}/prices", ['prices' => [
        ['product_id' => $good->id, 'price' => 5000],
        $badRow,
    ]])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => [$errorKey]]]);

    expect(OutletPrice::count())->toBe(0);
})->with([
    'zero price' => [['product_id' => 0, 'price' => 0], 'prices.1.price'],
    'negative price' => [['product_id' => 0, 'price' => -100], 'prices.1.price'],
    'decimal price' => [['product_id' => 0, 'price' => 5000.5], 'prices.1.price'],
    'unknown product' => [['product_id' => 999999, 'price' => 5000], 'prices.1.product_id'],
]);

it('rejects the same product twice in one request', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->putJson("/api/v1/outlets/{$outlet->id}/prices", ['prices' => [
        ['product_id' => $product->id, 'price' => 5000],
        ['product_id' => $product->id, 'price' => 6000],
    ]])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['prices.1.product_id']]]);
});

it('limits a bulk upsert to 500 rows', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Admin);

    $rows = array_map(fn (int $i): array => ['product_id' => $i, 'price' => 1000], range(1, 501));

    $this->putJson("/api/v1/outlets/{$outlet->id}/prices", ['prices' => $rows])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['prices']]]);
});

it('allows a price for an inactive product', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->inactive()->create();
    actingAsRole(Role::Admin);

    $this->putJson("/api/v1/outlets/{$outlet->id}/prices", ['prices' => [
        ['product_id' => $product->id, 'price' => 5000],
    ]])->assertOk();
});

it('blocks a store head from setting prices at another outlet', function () {
    $other = Outlet::factory()->create();
    $product = Product::factory()->create();
    actingAsRole(Role::StoreHead);

    $this->putJson("/api/v1/outlets/{$other->id}/prices", ['prices' => [
        ['product_id' => $product->id, 'price' => 5000],
    ]])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('forbids supervisors and cashiers from changing prices at their own outlet', function (Role $role) {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->pricedAt($outlet, 5000)->create();
    actingAsRole($role, $outlet);

    $this->putJson("/api/v1/outlets/{$outlet->id}/prices", ['prices' => [
        ['product_id' => $product->id, 'price' => 6000],
    ]])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

    $this->deleteJson("/api/v1/outlets/{$outlet->id}/prices/{$product->id}")->assertForbidden();
    $this->getJson("/api/v1/outlets/{$outlet->id}/prices")->assertOk();
})->with([Role::Supervisor, Role::Cashier]);

it('deletes a price and records price.deleted', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->pricedAt($outlet, 5000)->create();
    actingAsRole(Role::StoreHead, $outlet);

    $this->deleteJson("/api/v1/outlets/{$outlet->id}/prices/{$product->id}")->assertOk();

    expect(OutletPrice::count())->toBe(0)
        ->and(AuditLog::where('action', 'price.deleted')->sole()->payload)
        ->toEqual(['outlet_id' => $outlet->id, 'product_id' => $product->id, 'old_price' => 5000]);
});

it('returns not found when deleting a price that does not exist', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->deleteJson("/api/v1/outlets/{$outlet->id}/prices/{$product->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');
});
