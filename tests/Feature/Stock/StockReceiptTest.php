<?php

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Services\StockReceiptService;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create();
    $this->receiptsUrl = "/api/v1/outlets/{$this->outlet->id}/stock/receipts";
    $this->balanceAt = fn (Product $product): ?StockBalance => StockBalance::query()
        ->where('outlet_id', $this->outlet->id)
        ->where('product_id', $product->id)
        ->first();
    $this->seed = fn (Product $product, int $qty, int $avg) => StockBalance::factory()->create([
        'outlet_id' => $this->outlet->id,
        'product_id' => $product->id,
        'qty' => $qty,
        'avg_cost' => $avg,
    ]);
});

it('creates a receipt, movements, updated avg_cost and an audit entry', function () {
    $p1 = Product::factory()->create(['sku' => 'P-1']);
    $p2 = Product::factory()->create(['sku' => 'P-2']);
    ($this->seed)($p1, 10, 4000);
    $supplier = Supplier::factory()->create(['name' => 'PT Sumber']);
    $user = actingAsRole(Role::StoreHead, $this->outlet);

    $response = $this->postJson($this->receiptsUrl, [
        'supplier_id' => $supplier->id,
        'document_no' => 'SJ-001',
        'items' => [
            ['product_id' => $p1->id, 'qty' => 20, 'unit_cost' => 4600],
            ['product_id' => $p2->id, 'qty' => 12, 'unit_cost' => 2500],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('message', 'Penerimaan barang disimpan.')
        ->assertJsonPath('data.supplier_id', $supplier->id)
        ->assertJsonPath('data.supplier_name', 'PT Sumber')
        ->assertJsonPath('data.document_no', 'SJ-001')
        ->assertJsonPath('data.total_cost', 122000)
        ->assertJsonPath('data.item_count', 2)
        ->assertJsonPath('data.created_by.id', $user->id)
        ->assertJsonPath('data.created_by.name', $user->name)
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.items.0.product_id', $p1->id)
        ->assertJsonPath('data.items.0.sku', 'P-1')
        ->assertJsonPath('data.items.0.qty', 20)
        ->assertJsonPath('data.items.0.unit_cost', 4600)
        ->assertJsonPath('data.items.0.line_cost', 92000);

    $receiptId = $response->json('data.id');
    $receipt = StockReceipt::findOrFail($receiptId);
    expect($receipt->outlet_id)->toBe($this->outlet->id)
        ->and($receipt->total_cost)->toBe(122000)
        ->and($receipt->created_by)->toBe($user->id);

    $b1 = ($this->balanceAt)($p1);
    $b2 = ($this->balanceAt)($p2);
    expect($b1->qty)->toBe(30)->and($b1->avg_cost)->toBe(4400)
        ->and($b2->qty)->toBe(12)->and($b2->avg_cost)->toBe(2500);

    $movements = StockMovement::query()->orderBy('product_id')->get();
    expect($movements)->toHaveCount(2)
        ->and($movements->pluck('type')->unique()->all())->toBe([StockMovementType::Receive])
        ->and($movements->pluck('reference_type')->unique()->all())->toBe(['stock_receipt'])
        ->and($movements->pluck('reference_id')->unique()->all())->toBe([$receiptId])
        ->and($movements->pluck('unit_cost')->all())->toBe([4600, 2500]);

    $log = AuditLog::where('action', 'stock.received')->sole();
    expect($log->subject_type)->toBe('stock_receipt')
        ->and($log->subject_id)->toBe($receiptId)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->payload)->toEqual([
            'outlet_id' => $this->outlet->id,
            'receipt_id' => $receiptId,
            'item_count' => 2,
            'total_cost' => 122000,
        ]);
});

it('rejects unknown and inactive suppliers', function () {
    $p1 = Product::factory()->create();
    $inactive = Supplier::factory()->inactive()->create();
    actingAsRole(Role::StoreHead, $this->outlet);

    foreach ([$inactive->id, 999999] as $supplierId) {
        $this->postJson($this->receiptsUrl, [
            'supplier_id' => $supplierId,
            'items' => [['product_id' => $p1->id, 'qty' => 1, 'unit_cost' => 100]],
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['errors' => ['supplier_id']]]);
    }

    expect(StockReceipt::count())->toBe(0);
});

it('keeps the supplier name on old receipts after a rename', function () {
    $p1 = Product::factory()->create();
    $supplier = Supplier::factory()->create(['name' => 'Nama Lama']);
    actingAsRole(Role::StoreHead, $this->outlet);

    $id = $this->postJson($this->receiptsUrl, [
        'supplier_id' => $supplier->id,
        'items' => [['product_id' => $p1->id, 'qty' => 1, 'unit_cost' => 100]],
    ])->assertCreated()->json('data.id');

    $this->patchJson("/api/v1/suppliers/{$supplier->id}", ['name' => 'Nama Baru'])->assertOk();

    $this->getJson("{$this->receiptsUrl}/{$id}")
        ->assertOk()
        ->assertJsonPath('data.supplier_id', $supplier->id)
        ->assertJsonPath('data.supplier_name', 'Nama Lama');
});

it('requires unit_cost on every row', function () {
    $p1 = Product::factory()->create();
    $p2 = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson($this->receiptsUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 5, 'unit_cost' => 1000],
        ['product_id' => $p2->id, 'qty' => 5],
    ]])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['errors' => ['items.1.unit_cost']]]);

    expect(StockReceipt::count())->toBe(0)
        ->and(StockMovement::count())->toBe(0);
});

it('validates header lengths, items and duplicates', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson($this->receiptsUrl, [
        'supplier_name' => 'Teks bebas',
        'document_no' => str_repeat('b', 101),
        'note' => str_repeat('c', 1001),
        'items' => [
            ['product_id' => $p1->id, 'qty' => 1, 'unit_cost' => 1],
            ['product_id' => $p1->id, 'qty' => 0, 'unit_cost' => -1],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => [
            'supplier_name', 'document_no', 'note', 'items.1.product_id', 'items.1.qty', 'items.1.unit_cost',
        ]]]);

    $this->postJson($this->receiptsUrl, ['items' => []])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['items']]]);

    expect(StockReceipt::count())->toBe(0);
});

it('accepts unit_cost 0 for free goods', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson($this->receiptsUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 4, 'unit_cost' => 0],
    ]])
        ->assertCreated()
        ->assertJsonPath('data.total_cost', 0);

    $balance = ($this->balanceAt)($p1);
    expect($balance->qty)->toBe(4)->and($balance->avg_cost)->toBe(0);
});

it('sets avg_cost to the incoming cost when stock was negative', function () {
    $p1 = Product::factory()->create();
    ($this->seed)($p1, -3, 4000);
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->receiptsUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 10, 'unit_cost' => 5000],
    ]])->assertCreated();

    $balance = ($this->balanceAt)($p1);
    expect($balance->qty)->toBe(7)->and($balance->avg_cost)->toBe(5000);
});

it('allows inactive products', function () {
    $p1 = Product::factory()->inactive()->create();
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->receiptsUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 2, 'unit_cost' => 1500],
    ]])->assertCreated();

    expect(($this->balanceAt)($p1)->qty)->toBe(2);
});

it('lists and shows receipts of the outlet only', function () {
    $p1 = Product::factory()->create(['sku' => 'L-1']);
    $other = Outlet::factory()->create();
    $user = actingAsRole(Role::Admin);
    $service = app(StockReceiptService::class);

    $first = $service->create($this->outlet, ['supplier_id' => Supplier::factory()->create(['name' => 'A'])->id], [
        ['product_id' => $p1->id, 'qty' => 1, 'unit_cost' => 100],
    ]);
    $this->travel(1)->minutes();
    $second = $service->create($this->outlet, ['supplier_id' => Supplier::factory()->create(['name' => 'B'])->id], [
        ['product_id' => $p1->id, 'qty' => 2, 'unit_cost' => 100],
    ]);
    $foreign = $service->create($other, [], [
        ['product_id' => $p1->id, 'qty' => 3, 'unit_cost' => 100],
    ]);

    $this->getJson($this->receiptsUrl.'?per_page=10')
        ->assertOk()
        ->assertJsonPath('message', 'Daftar penerimaan barang.')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('data.1.id', $first->id)
        ->assertJsonPath('data.0.item_count', 1)
        ->assertJsonPath('data.0.created_by.id', $user->id)
        ->assertJsonMissingPath('data.0.items')
        ->assertJsonPath('meta.total', 2);

    $this->getJson($this->receiptsUrl.'?per_page=101')->assertUnprocessable();

    $this->getJson("{$this->receiptsUrl}/{$first->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Detail penerimaan barang.')
        ->assertJsonPath('data.id', $first->id)
        ->assertJsonPath('data.supplier_name', 'A')
        ->assertJsonPath('data.items.0.sku', 'L-1')
        ->assertJsonPath('data.items.0.qty', 1);

    $this->getJson("{$this->receiptsUrl}/{$foreign->id}")->assertNotFound();
});

it('hides cost fields from cashiers on receipt detail', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::Admin);
    $receipt = app(StockReceiptService::class)->create($this->outlet, [], [
        ['product_id' => $p1->id, 'qty' => 5, 'unit_cost' => 700],
    ]);

    actingAsRole(Role::Cashier, $this->outlet);

    $response = $this->getJson("{$this->receiptsUrl}/{$receipt->id}")
        ->assertOk()
        ->assertJsonPath('data.items.0.qty', 5);

    expect($response->json('data'))->not->toHaveKey('total_cost')
        ->and($response->json('data.items.0'))->not->toHaveKey('unit_cost')
        ->and($response->json('data.items.0'))->not->toHaveKey('line_cost');

    $list = $this->getJson($this->receiptsUrl)->assertOk();
    expect($list->json('data.0'))->not->toHaveKey('total_cost');
});

it('forbids supervisors and cashiers from creating receipts', function (Role $role) {
    $p1 = Product::factory()->create();
    actingAsRole($role, $this->outlet);

    $this->postJson($this->receiptsUrl, ['items' => [
        ['product_id' => $p1->id, 'qty' => 1, 'unit_cost' => 100],
    ]])->assertForbidden();

    expect(StockReceipt::count())->toBe(0)
        ->and(StockMovement::count())->toBe(0);
})->with([Role::Supervisor, Role::Cashier]);

it('forbids users of another outlet from reading receipts', function () {
    actingAsRole(Role::StoreHead);

    $this->getJson($this->receiptsUrl)->assertForbidden();
});
