<?php

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create(['timezone' => 'Asia/Makassar']);
    $this->stockUrl = "/api/v1/outlets/{$this->outlet->id}/stock";
    $this->movementsUrl = "/api/v1/outlets/{$this->outlet->id}/stock/movements";
    $this->balance = fn (Product $product, int $qty, int $avg, ?Outlet $outlet = null) => StockBalance::factory()->create([
        'outlet_id' => ($outlet ?? $this->outlet)->id,
        'product_id' => $product->id,
        'qty' => $qty,
        'avg_cost' => $avg,
    ]);
    $this->movement = fn (Product $product, StockMovementType $type, int $qty, string $createdAtUtc, int $unitCost = 0) => tap((new StockMovement)->forceFill([
        'outlet_id' => $this->outlet->id,
        'product_id' => $product->id,
        'type' => $type,
        'qty_change' => $qty,
        'unit_cost' => $unitCost,
        'note' => $type === StockMovementType::Adjustment ? 'Koreksi' : null,
        'created_by' => User::factory()->create()->id,
        // Ledger append-only: created_at harus diisi saat INSERT.
        'created_at' => CarbonImmutable::parse($createdAtUtc, 'UTC'),
    ]))->save();
});

it('lists active products with qty 0 when they have no movements', function () {
    $a = Product::factory()->create(['name' => 'Apel', 'sku' => 'A-1']);
    $b = Product::factory()->create(['name' => 'Beras', 'sku' => 'B-1']);
    ($this->balance)($b, 7, 1000);
    // Saldo di gerai lain tidak boleh ikut.
    ($this->balance)($a, 99, 500, Outlet::factory()->create());
    actingAsRole(Role::Cashier, $this->outlet);

    $this->getJson($this->stockUrl)
        ->assertOk()
        ->assertJsonPath('message', 'Daftar stok.')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.product_id', $a->id)
        ->assertJsonPath('data.0.sku', 'A-1')
        ->assertJsonPath('data.0.name', 'Apel')
        ->assertJsonPath('data.0.unit', 'pcs')
        ->assertJsonPath('data.0.qty', 0)
        ->assertJsonPath('data.0.is_negative', false)
        ->assertJsonPath('data.1.product_id', $b->id)
        ->assertJsonPath('data.1.qty', 7)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 15);
});

it('searches products by name, sku and barcode', function () {
    Product::factory()->create(['name' => 'Kopi Susu', 'sku' => 'KS-1']);
    Product::factory()->withBarcode('8990001')->create(['name' => 'Teh', 'sku' => 'TH-1']);
    Product::factory()->create(['name' => 'Gula', 'sku' => 'GL-1']);
    actingAsRole(Role::Supervisor, $this->outlet);

    $this->getJson("{$this->stockUrl}?search=kopi")->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'KS-1');
    $this->getJson("{$this->stockUrl}?search=GL")->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'GL-1');
    $this->getJson("{$this->stockUrl}?search=8990001")->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'TH-1');
});

it('filters negative stock with status=negative', function () {
    $ok = Product::factory()->create(['name' => 'A']);
    $neg = Product::factory()->create(['name' => 'B']);
    Product::factory()->create(['name' => 'C']);
    ($this->balance)($ok, 3, 100);
    ($this->balance)($neg, -4, 100);
    actingAsRole(Role::Cashier, $this->outlet);

    $this->getJson("{$this->stockUrl}?status=negative")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.product_id', $neg->id)
        ->assertJsonPath('data.0.qty', -4)
        ->assertJsonPath('data.0.is_negative', true);
});

it('filters by category', function () {
    $p = Product::factory()->create();
    Product::factory()->create();
    actingAsRole(Role::Cashier, $this->outlet);

    $this->getJson("{$this->stockUrl}?category_id={$p->category_id}")
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.product_id', $p->id);
});

it('includes inactive products only with include_inactive=1', function () {
    Product::factory()->create(['name' => 'Aktif']);
    $inactive = Product::factory()->inactive()->create(['name' => 'Nonaktif']);
    actingAsRole(Role::Cashier, $this->outlet);

    $this->getJson($this->stockUrl)->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Aktif');
    $this->getJson("{$this->stockUrl}?include_inactive=1")
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1.product_id', $inactive->id);
});

it('shows avg_cost, stock_value and meta.total_stock_value to store heads', function () {
    $p1 = Product::factory()->create(['name' => 'P1']);
    $p2 = Product::factory()->create(['name' => 'P2']);
    $p3 = Product::factory()->create(['name' => 'P3']);
    $inactive = Product::factory()->inactive()->create(['name' => 'P4']);
    ($this->balance)($p1, 10, 4000);
    ($this->balance)($p2, -2, 3000);
    ($this->balance)($inactive, 5, 1000);
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->getJson($this->stockUrl)
        ->assertOk()
        ->assertJsonPath('data.0.avg_cost', 4000)
        ->assertJsonPath('data.0.stock_value', 40000)
        ->assertJsonPath('data.1.avg_cost', 3000)
        ->assertJsonPath('data.1.stock_value', 0)
        ->assertJsonPath('data.2.product_id', $p3->id)
        ->assertJsonPath('data.2.avg_cost', 0)
        ->assertJsonPath('data.2.stock_value', 0)
        ->assertJsonPath('meta.total_stock_value', 40000)
        ->assertJsonPath('meta.total', 3);
});

it('omits every cost key for supervisors and cashiers', function (Role $role) {
    $p = Product::factory()->create();
    ($this->balance)($p, 10, 4000);
    ($this->movement)($p, StockMovementType::Receive, 10, '2026-12-01 01:00:00', 4000);
    actingAsRole($role, $this->outlet);

    $list = $this->getJson($this->stockUrl)->assertOk();
    expect($list->json('data.0'))->not->toHaveKey('avg_cost')->not->toHaveKey('stock_value')
        ->and($list->json('meta'))->not->toHaveKey('total_stock_value');

    $movements = $this->getJson($this->movementsUrl)->assertOk();
    expect($movements->json('data.0'))->not->toHaveKey('unit_cost');
})->with([Role::Supervisor, Role::Cashier]);

it('lists movements newest first with product and creator', function () {
    $p = Product::factory()->create(['sku' => 'M-1', 'name' => 'Mie']);
    $old = ($this->movement)($p, StockMovementType::Initial, 10, '2026-12-01 01:00:00', 2500);
    $new = ($this->movement)($p, StockMovementType::Receive, 5, '2026-12-02 01:00:00', 3000);
    actingAsRole(Role::Admin);

    $this->getJson($this->movementsUrl)
        ->assertOk()
        ->assertJsonPath('message', 'Riwayat mutasi stok.')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $new->id)
        ->assertJsonPath('data.0.product', ['id' => $p->id, 'sku' => 'M-1', 'name' => 'Mie'])
        ->assertJsonPath('data.0.type', 'receive')
        ->assertJsonPath('data.0.qty_change', 5)
        ->assertJsonPath('data.0.unit_cost', 3000)
        ->assertJsonPath('data.0.reference_type', null)
        ->assertJsonPath('data.0.reference_id', null)
        ->assertJsonPath('data.0.note', null)
        ->assertJsonPath('data.0.created_by.id', $new->created_by)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonPath('meta.total', 2);
});

it('filters movements by product, type and outlet-local date', function () {
    $p = Product::factory()->create();
    $other = Product::factory()->create();
    // 23:30 WITA tanggal 3
    $a = ($this->movement)($p, StockMovementType::Receive, 1, '2026-12-03 15:30:00');
    // 00:30 WITA tanggal 4
    ($this->movement)($p, StockMovementType::Receive, 1, '2026-12-03 16:30:00');
    // 00:30 WITA tanggal 3 (16:30 UTC tanggal 2) — masuk rentang
    $c = ($this->movement)($p, StockMovementType::Adjustment, -1, '2026-12-02 16:30:00');
    // 23:30 WITA tanggal 2 — di luar rentang
    ($this->movement)($p, StockMovementType::Receive, 1, '2026-12-02 15:30:00');
    ($this->movement)($other, StockMovementType::Receive, 1, '2026-12-03 10:00:00');
    actingAsRole(Role::Cashier, $this->outlet);

    $this->getJson("{$this->movementsUrl}?product_id={$p->id}&date_from=2026-12-03&date_to=2026-12-03")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $a->id)
        ->assertJsonPath('data.1.id', $c->id);

    $this->getJson("{$this->movementsUrl}?product_id={$p->id}&type=receive&date_from=2026-12-03&date_to=2026-12-03")
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $a->id);
});

it('validates movement filters', function () {
    actingAsRole(Role::Cashier, $this->outlet);

    $this->getJson("{$this->movementsUrl}?type=foo&date_from=03-12-2026")
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['type', 'date_from']]]);
    $this->getJson("{$this->movementsUrl}?date_from=2026-12-04&date_to=2026-12-03")
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['date_to']]]);
    $this->getJson("{$this->stockUrl}?per_page=101")
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['per_page']]]);
});

it('forbids another outlet', function () {
    actingAsRole(Role::StoreHead);

    $this->getJson($this->stockUrl)
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
    $this->getJson($this->movementsUrl)
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});
