<?php

use App\DTOs\StockLine;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Services\StockService;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create();
    $this->initialUrl = "/api/v1/outlets/{$this->outlet->id}/stock/initial";
    $this->balanceAt = fn (Product $product): ?StockBalance => StockBalance::query()
        ->where('outlet_id', $this->outlet->id)
        ->where('product_id', $product->id)
        ->first();
});

it('initializes stock with cost and audits it', function () {
    $p1 = Product::factory()->create(['sku' => 'P-1']);
    $p2 = Product::factory()->create(['sku' => 'P-2']);
    $user = actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 100, 'unit_cost' => 4000],
        ['product_id' => $p2->id, 'qty' => 5],
    ]])
        ->assertCreated()
        ->assertJsonPath('message', 'Stok awal disimpan.')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.product_id', $p1->id)
        ->assertJsonPath('data.0.sku', 'P-1')
        ->assertJsonPath('data.0.qty', 100)
        ->assertJsonPath('data.0.is_negative', false)
        ->assertJsonPath('data.0.avg_cost', 4000)
        ->assertJsonPath('data.0.stock_value', 400000);

    $b1 = ($this->balanceAt)($p1);
    $b2 = ($this->balanceAt)($p2);
    expect($b1->qty)->toBe(100)->and($b1->avg_cost)->toBe(4000)
        ->and($b2->qty)->toBe(5)->and($b2->avg_cost)->toBe(0);

    $movements = StockMovement::query()->orderBy('product_id')->get();
    expect($movements)->toHaveCount(2)
        ->and($movements->pluck('type')->unique()->all())->toBe([StockMovementType::Initial])
        ->and($movements->pluck('unit_cost')->all())->toBe([4000, 0])
        ->and($movements->pluck('created_by')->unique()->all())->toBe([$user->id]);

    $log = AuditLog::where('action', 'stock.initialized')->sole();
    expect($log->subject_type)->toBe('outlet')
        ->and($log->subject_id)->toBe($this->outlet->id)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->payload)->toEqual([
            'outlet_id' => $this->outlet->id,
            'items' => [
                ['product_id' => $p1->id, 'qty' => 100, 'unit_cost' => 4000],
                ['product_id' => $p2->id, 'qty' => 5, 'unit_cost' => 0],
            ],
        ]);
});

it('rejects initial stock for a product that already has movements', function () {
    $p1 = Product::factory()->create(['sku' => 'FRESH-1']);
    $p2 = Product::factory()->create(['sku' => 'USED-1']);
    actingAsRole(Role::Admin);

    app(StockService::class)->apply($this->outlet->id, [
        new StockLine($p2->id, StockMovementType::Receive, 10, 3000),
    ]);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 10, 'unit_cost' => 1000],
        ['product_id' => $p2->id, 'qty' => 10, 'unit_cost' => 1000],
    ]])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'STOCK_ALREADY_INITIALIZED')
        ->assertJsonPath('message', 'Stok awal hanya bisa diisi sekali. Produk berikut sudah punya riwayat stok: USED-1. Gunakan stock opname untuk koreksi.');

    expect(StockMovement::count())->toBe(1)
        ->and(($this->balanceAt)($p1))->toBeNull()
        ->and(($this->balanceAt)($p2)->qty)->toBe(10)
        ->and(AuditLog::where('action', 'stock.initialized')->exists())->toBeFalse();
});

it('rejects the whole request when one row is invalid', function () {
    $p1 = Product::factory()->create();
    $p2 = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 10],
        ['product_id' => $p2->id, 'qty' => 0],
    ]])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['errors' => ['items.1.qty']]]);

    expect(StockMovement::count())->toBe(0);
});

it('rejects duplicate and unknown product ids', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 1],
        ['product_id' => $p1->id, 'qty' => 2],
    ]])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['items.1.product_id']]]);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => 999999, 'qty' => 1],
    ]])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['items.0.product_id']]]);

    $this->postJson($this->initialUrl, ['items' => []])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['items']]]);

    expect(StockMovement::count())->toBe(0);
});

it('rejects qty above 1_000_000 and unit_cost above 1_000_000_000', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 1_000_001, 'unit_cost' => 1_000_000_001],
    ]])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['items.0.qty', 'items.0.unit_cost']]]);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 1_000_000, 'unit_cost' => 1_000_000_000],
    ]])->assertCreated();
});

it('forbids supervisors and cashiers', function (Role $role) {
    $p1 = Product::factory()->create();
    actingAsRole($role, $this->outlet);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 1],
    ]])->assertForbidden();

    expect(StockMovement::count())->toBe(0);
})->with([Role::Supervisor, Role::Cashier]);

it('forbids a store head of another outlet', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::StoreHead);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 1],
    ]])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');

    expect(StockMovement::count())->toBe(0);
});

it('allows inactive products', function () {
    $p1 = Product::factory()->inactive()->create();
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->initialUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 3, 'unit_cost' => 2500],
    ]])->assertCreated();

    expect(($this->balanceAt)($p1)->qty)->toBe(3);
});

it('lets only admins and the outlet store head view cost', function () {
    // Kebijakan viewCost: hanya admin dan kepala toko gerai itu.
    $outlet = $this->outlet;
    $supervisor = actingAsRole(Role::Supervisor, $outlet);
    $storeHead = actingAsRole(Role::StoreHead, $outlet);
    $admin = actingAsRole(Role::Admin);
    $otherHead = actingAsRole(Role::StoreHead);

    expect($supervisor->can('viewCost', [StockBalance::class, $outlet]))->toBeFalse()
        ->and($supervisor->can('viewAny', [StockBalance::class, $outlet]))->toBeTrue()
        ->and($storeHead->can('viewCost', [StockBalance::class, $outlet]))->toBeTrue()
        ->and($admin->can('viewCost', [StockBalance::class, $outlet]))->toBeTrue()
        ->and($otherHead->can('viewCost', [StockBalance::class, $outlet]))->toBeFalse()
        ->and($otherHead->can('viewAny', [StockBalance::class, $outlet]))->toBeFalse();
});
