<?php

use App\DTOs\StockLine;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Services\StockOpnameService;
use App\Services\StockService;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create();
    $this->opnamesUrl = "/api/v1/outlets/{$this->outlet->id}/stock/opnames";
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

it('computes the difference from stock at save time, after a sale that happened before the shelf was counted', function () {
    $p1 = Product::factory()->create(['sku' => 'M-1']);
    ($this->seed)($p1, 20, 3000);
    $user = actingAsRole(Role::StoreHead, $this->outlet);

    // Kasir menjual 1 sebelum rak ini dihitung: saldo sistem 20 → 19, lalu rak dihitung 18.
    // Selisih = 18 − 19 = −1, saldo akhir 18.
    app(StockService::class)->recordSale($this->outlet->id, 1, [$p1->id => 1]);

    $response = $this->postJson($this->opnamesUrl, [
        'reason' => 'Opname rak minuman',
        'items' => [['product_id' => $p1->id, 'counted_qty' => 18]],
    ])
        ->assertCreated()
        ->assertJsonPath('message', 'Stock opname disimpan.')
        ->assertJsonPath('data.reason', 'Opname rak minuman')
        ->assertJsonPath('data.created_by.id', $user->id)
        ->assertJsonPath('data.created_by.name', $user->name)
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.product_id', $p1->id)
        ->assertJsonPath('data.items.0.sku', 'M-1')
        ->assertJsonPath('data.items.0.name', $p1->name)
        ->assertJsonPath('data.items.0.system_qty', 19)
        ->assertJsonPath('data.items.0.counted_qty', 18)
        ->assertJsonPath('data.items.0.difference', -1)
        ->assertJsonPath('data.items.0.status', 'short');

    $opnameId = $response->json('data.id');
    $opname = StockOpname::findOrFail($opnameId);
    expect($opname->outlet_id)->toBe($this->outlet->id)
        ->and($opname->created_by)->toBe($user->id);

    expect(($this->balanceAt)($p1)->qty)->toBe(18);

    $adjustment = StockMovement::query()->where('type', StockMovementType::Adjustment)->sole();
    expect($adjustment->product_id)->toBe($p1->id)
        ->and($adjustment->qty_change)->toBe(-1)
        ->and($adjustment->unit_cost)->toBe(3000)
        ->and($adjustment->reference_type)->toBe('stock_opname')
        ->and($adjustment->reference_id)->toBe($opnameId)
        ->and($adjustment->note)->toBe('Opname rak minuman');
});

it('records matching rows without a movement', function () {
    $p1 = Product::factory()->create();
    $p2 = Product::factory()->create();
    ($this->seed)($p1, 10, 1000);
    ($this->seed)($p2, 5, 2000);
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->opnamesUrl, [
        'reason' => 'Opname bulanan',
        'items' => [
            ['product_id' => $p1->id, 'counted_qty' => 12],
            ['product_id' => $p2->id, 'counted_qty' => 5],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.items.0.difference', 2)
        ->assertJsonPath('data.items.0.status', 'over')
        ->assertJsonPath('data.items.1.product_id', $p2->id)
        ->assertJsonPath('data.items.1.system_qty', 5)
        ->assertJsonPath('data.items.1.counted_qty', 5)
        ->assertJsonPath('data.items.1.difference', 0)
        ->assertJsonPath('data.items.1.status', 'match');

    expect(StockOpnameItem::count())->toBe(2)
        ->and(StockMovement::where('product_id', $p2->id)->count())->toBe(0)
        ->and(StockMovement::where('product_id', $p1->id)->sole()->qty_change)->toBe(2)
        ->and(($this->balanceAt)($p1)->qty)->toBe(12)
        ->and(($this->balanceAt)($p2)->qty)->toBe(5);
});

it('creates a zero balance row for products never stocked', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->opnamesUrl, [
        'reason' => 'Barang ditemukan',
        'items' => [['product_id' => $p1->id, 'counted_qty' => 3]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.items.0.system_qty', 0)
        ->assertJsonPath('data.items.0.difference', 3);

    expect(($this->balanceAt)($p1)->qty)->toBe(3);
});

it('accepts counted_qty 0 and requires a reason', function () {
    $p1 = Product::factory()->create();
    ($this->seed)($p1, 4, 1500);
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->opnamesUrl, [
        'items' => [['product_id' => $p1->id, 'counted_qty' => 0]],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['errors' => ['reason']]]);

    expect(StockOpname::count())->toBe(0);

    $this->postJson($this->opnamesUrl, [
        'reason' => 'Barang rusak semua',
        'items' => [['product_id' => $p1->id, 'counted_qty' => 0]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.items.0.difference', -4)
        ->assertJsonPath('data.items.0.status', 'short');

    expect(($this->balanceAt)($p1)->qty)->toBe(0);
});

it('validates reason length, items, quantities and duplicates', function () {
    $p1 = Product::factory()->create();
    actingAsRole(Role::Admin);

    $this->postJson($this->opnamesUrl, [
        'reason' => str_repeat('a', 256),
        'items' => [
            ['product_id' => $p1->id, 'counted_qty' => 1],
            ['product_id' => $p1->id, 'counted_qty' => -1],
            ['product_id' => 999999, 'counted_qty' => 1_000_001],
            ['counted_qty' => 'x'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => [
            'reason', 'items.1.product_id', 'items.1.counted_qty', 'items.2.product_id',
            'items.2.counted_qty', 'items.3.product_id', 'items.3.counted_qty',
        ]]]);

    $this->postJson($this->opnamesUrl, ['reason' => 'x', 'items' => []])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['items']]]);

    $tooMany = array_map(fn (int $i): array => ['product_id' => $p1->id, 'counted_qty' => 1], range(1, 501));
    $this->postJson($this->opnamesUrl, ['reason' => 'x', 'items' => $tooMany])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['items']]]);

    expect(StockOpname::count())->toBe(0);
});

it('values the difference with the current avg_cost for managers', function () {
    $p1 = Product::factory()->create();
    $p2 = Product::factory()->create();
    ($this->seed)($p1, 10, 4400);
    ($this->seed)($p2, 6, 2500);
    actingAsRole(Role::StoreHead, $this->outlet);

    $response = $this->postJson($this->opnamesUrl, [
        'reason' => 'Opname gudang',
        'items' => [
            ['product_id' => $p1->id, 'counted_qty' => 7],
            ['product_id' => $p2->id, 'counted_qty' => 6],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.items.0.unit_cost', 4400)
        ->assertJsonPath('data.items.0.value_difference', -13200)
        ->assertJsonPath('data.items.1.unit_cost', 2500)
        ->assertJsonPath('data.items.1.value_difference', 0)
        ->assertJsonPath('data.total_value_difference', -13200);

    // Detail tetap memakai modal saat opname walau modal rata-rata berubah sesudahnya.
    app(StockService::class)->apply($this->outlet->id, [
        new StockLine($p1->id, StockMovementType::Receive, 7, 6000),
    ]);

    $this->getJson("{$this->opnamesUrl}/{$response->json('data.id')}")
        ->assertOk()
        ->assertJsonPath('data.items.0.unit_cost', 4400)
        ->assertJsonPath('data.items.0.value_difference', -13200)
        ->assertJsonPath('data.total_value_difference', -13200);
});

it('hides cost fields from supervisors and cashiers', function (Role $role) {
    $p1 = Product::factory()->create();
    ($this->seed)($p1, 10, 4400);
    actingAsRole(Role::Admin);
    $opname = app(StockOpnameService::class)->create($this->outlet, 'Opname', [$p1->id => 7]);

    actingAsRole($role, $this->outlet);

    $response = $this->getJson("{$this->opnamesUrl}/{$opname->id}")
        ->assertOk()
        ->assertJsonPath('data.items.0.difference', -3)
        ->assertJsonPath('data.items.0.status', 'short');

    expect($response->json('data'))->not->toHaveKey('total_value_difference')
        ->and($response->json('data.items.0'))->not->toHaveKey('unit_cost')
        ->and($response->json('data.items.0'))->not->toHaveKey('value_difference');

    $list = $this->getJson($this->opnamesUrl)->assertOk();
    expect($list->json('data.0'))->not->toHaveKey('total_value_difference');
})->with([Role::Supervisor, Role::Cashier]);

it('audits only changed rows', function () {
    $p1 = Product::factory()->create();
    $p2 = Product::factory()->create();
    ($this->seed)($p1, 10, 1000);
    ($this->seed)($p2, 5, 2000);
    $user = actingAsRole(Role::StoreHead, $this->outlet);

    $opnameId = $this->postJson($this->opnamesUrl, [
        'reason' => 'Opname akhir bulan',
        'items' => [
            ['product_id' => $p1->id, 'counted_qty' => 8],
            ['product_id' => $p2->id, 'counted_qty' => 5],
        ],
    ])->assertCreated()->json('data.id');

    $log = AuditLog::where('action', 'stock.opname')->sole();
    expect($log->subject_type)->toBe('stock_opname')
        ->and($log->subject_id)->toBe($opnameId)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->payload)->toEqual([
            'outlet_id' => $this->outlet->id,
            'opname_id' => $opnameId,
            'reason' => 'Opname akhir bulan',
            'changed' => [
                ['product_id' => $p1->id, 'system_qty' => 10, 'counted_qty' => 8, 'difference' => -2],
            ],
        ]);
});

it('allows inactive products', function () {
    $p1 = Product::factory()->inactive()->create();
    ($this->seed)($p1, 2, 1000);
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson($this->opnamesUrl, [
        'reason' => 'Sisa produk lama',
        'items' => [['product_id' => $p1->id, 'counted_qty' => 1]],
    ])->assertCreated();

    expect(($this->balanceAt)($p1)->qty)->toBe(1);
});

it('lists and shows opnames of the outlet only', function () {
    $p1 = Product::factory()->create(['sku' => 'O-1']);
    $p2 = Product::factory()->create();
    $other = Outlet::factory()->create();
    $user = actingAsRole(Role::Admin);
    $service = app(StockOpnameService::class);

    $first = $service->create($this->outlet, 'Pertama', [$p1->id => 3]);
    $this->travel(1)->minutes();
    $second = $service->create($this->outlet, 'Kedua', [$p1->id => 3, $p2->id => 1]);
    $foreign = $service->create($other, 'Asing', [$p1->id => 1]);

    $this->getJson($this->opnamesUrl.'?per_page=10')
        ->assertOk()
        ->assertJsonPath('message', 'Daftar stock opname.')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('data.1.id', $first->id)
        ->assertJsonPath('data.0.reason', 'Kedua')
        ->assertJsonPath('data.0.item_count', 2)
        ->assertJsonPath('data.1.item_count', 1)
        ->assertJsonPath('data.0.created_by.id', $user->id)
        ->assertJsonMissingPath('data.0.items')
        ->assertJsonPath('meta.total', 2);

    $this->getJson($this->opnamesUrl.'?per_page=101')->assertUnprocessable();

    $this->getJson("{$this->opnamesUrl}/{$first->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Detail stock opname.')
        ->assertJsonPath('data.id', $first->id)
        ->assertJsonPath('data.reason', 'Pertama')
        ->assertJsonPath('data.item_count', 1)
        ->assertJsonPath('data.items.0.sku', 'O-1')
        ->assertJsonPath('data.items.0.counted_qty', 3);

    $this->getJson("{$this->opnamesUrl}/{$foreign->id}")->assertNotFound();
});

it('forbids supervisors and cashiers from creating opnames', function (Role $role) {
    $p1 = Product::factory()->create();
    actingAsRole($role, $this->outlet);

    $this->postJson($this->opnamesUrl, [
        'reason' => 'Opname',
        'items' => [['product_id' => $p1->id, 'counted_qty' => 1]],
    ])->assertForbidden();

    expect(StockOpname::count())->toBe(0)
        ->and(StockMovement::count())->toBe(0);
})->with([Role::Supervisor, Role::Cashier]);

it('forbids users of another outlet from reading opnames', function () {
    actingAsRole(Role::StoreHead);

    $this->getJson($this->opnamesUrl)->assertForbidden();
});
