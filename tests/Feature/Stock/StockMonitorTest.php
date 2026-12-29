<?php

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    // 2026-12-29 01:00 WITA, masih 2026-12-28 menurut UTC.
    $this->travelTo(CarbonImmutable::parse('2026-12-28 17:00:00', 'UTC'));
    $this->outlet = Outlet::factory()->create(['timezone' => 'Asia/Makassar']);
    $this->url = "/api/v1/outlets/{$this->outlet->id}/stock";

    // Produk dengan saldo dan mutasi pertama $ageDays hari lalu.
    $this->stocked = function (int $qty, int $ageDays, array $attributes = [], ?Outlet $outlet = null): Product {
        $outlet ??= $this->outlet;
        $product = Product::factory()->create($attributes);
        StockBalance::factory()->create(['outlet_id' => $outlet->id, 'product_id' => $product->id, 'qty' => $qty]);
        (new StockMovement)->forceFill([
            'outlet_id' => $outlet->id, 'product_id' => $product->id, 'type' => StockMovementType::Initial,
            'qty_change' => 1, 'unit_cost' => 0, 'created_by' => User::factory()->create()->id,
            'created_at' => CarbonImmutable::parse('2026-12-28 17:00:00', 'UTC')->subDays($ageDays),
        ])->save();

        return $product;
    };

    $this->sell = function (Product $product, int $qty, int $daysAgo, bool $voided = false, ?Outlet $outlet = null): void {
        $outlet ??= $this->outlet;
        $shift = Shift::factory()->create(['outlet_id' => $outlet->id]);
        $saleId = DB::table('sales')->insertGetId([
            'receipt_no' => Str::random(20), 'client_uuid' => Str::uuid(), 'outlet_id' => $outlet->id,
            'shift_id' => $shift->id, 'cashier_id' => $shift->cashier_id,
            'business_date' => CarbonImmutable::parse('2026-12-29')->subDays($daysAgo)->toDateString(),
            'subtotal' => 0, 'discount_total' => 0, 'grand_total' => 0, 'paid_total' => 0, 'change_amount' => 0,
            'created_at' => now(), 'updated_at' => now(),
            ...($voided ? [
                'status' => 'voided', 'voided_at' => now(), 'void_reason' => 'Salah',
                'voided_by' => User::factory()->create()->id, 'void_approved_by' => User::factory()->create()->id,
            ] : []),
        ]);
        DB::table('sale_items')->insert([
            'sale_id' => $saleId, 'product_id' => $product->id, 'product_name' => $product->name,
            'qty' => $qty, 'unit_price' => 0, 'line_total' => 0,
        ]);
    };

    $this->minimum = fn (Product $product, int $qty) => DB::table('stock_minimums')->insert([
        'outlet_id' => $this->outlet->id, 'product_id' => $product->id, 'min_qty' => $qty,
    ]);

    $this->row = fn (Product $product): array => collect($this->getJson("{$this->url}?per_page=100")->assertOk()->json('data'))
        ->firstWhere('product_id', $product->id);

    actingAsRole(Role::StoreHead, $this->outlet);
});

it('marks negative stock first, even when a minimum is set', function () {
    $p = ($this->stocked)(-1, 90);
    ($this->minimum)($p, 5);

    expect(($this->row)($p)['status'])->toBe('negative');
});

it('separates out of stock from dead products at the 60 day edge', function () {
    $sold = ($this->stocked)(0, 90);
    ($this->sell)($sold, 1, 59);
    $dead = ($this->stocked)(0, 90);
    ($this->sell)($dead, 1, 60);
    $kept = ($this->stocked)(0, 90);
    ($this->minimum)($kept, 3);

    expect(($this->row)($sold)['status'])->toBe('out')
        ->and(($this->row)($dead)['status'])->toBe('empty')
        ->and(($this->row)($kept)['status'])->toBe('out');
});

it('is critical when stock covers 7 days or less', function () {
    // 60 terjual dalam 30 hari = 2 per hari.
    $edge = ($this->stocked)(14, 90);
    ($this->sell)($edge, 60, 29);
    $above = ($this->stocked)(15, 90);
    ($this->sell)($above, 60, 0);

    expect(($this->row)($edge))->toMatchArray(['status' => 'critical', 'daily_sales' => 2, 'days_left' => 7])
        ->and(($this->row)($above))->toMatchArray(['status' => 'safe', 'days_left' => 7.5]);
});

it('ignores sales older than 30 days, voided sales and other outlets', function () {
    $p = ($this->stocked)(5, 90);
    ($this->sell)($p, 300, 30);
    ($this->sell)($p, 300, 1, voided: true);
    ($this->sell)($p, 300, 1, outlet: Outlet::factory()->create());

    expect(($this->row)($p))->toMatchArray(['status' => 'safe', 'daily_sales' => null, 'days_left' => null]);
});

it('divides by the days since the first movement for young products', function () {
    $p = ($this->stocked)(20, 20);
    ($this->sell)($p, 40, 5);

    expect(($this->row)($p))->toMatchArray(['daily_sales' => 2, 'days_left' => 10]);
});

it('uses the category minimum until 14 days of history', function () {
    $category = Category::factory()->create(['stock_minimum' => 12]);
    $young = ($this->stocked)(11, 13, ['category_id' => $category->id]);
    $enough = ($this->stocked)(12, 13, ['category_id' => $category->id]);
    $old = ($this->stocked)(11, 14, ['category_id' => $category->id]);
    ($this->sell)($young, 5, 1);

    expect(($this->row)($young))->toMatchArray(['status' => 'critical', 'daily_sales' => null])
        ->and(($this->row)($enough)['status'])->toBe('safe')
        ->and(($this->row)($old)['status'])->toBe('safe');
});

it('inherits the category minimum from the nearest ancestor', function () {
    $root = Category::factory()->create(['stock_minimum' => 50]);
    $middle = Category::factory()->create(['parent_id' => $root->id, 'stock_minimum' => 5]);
    $leaf = Category::factory()->create(['parent_id' => $middle->id]);
    $low = ($this->stocked)(4, 1, ['category_id' => $leaf->id]);
    $ok = ($this->stocked)(10, 1, ['category_id' => $leaf->id]);

    expect(($this->row)($low)['status'])->toBe('critical')
        ->and(($this->row)($ok)['status'])->toBe('safe');
});

it('lets the product minimum replace the automatic rule', function () {
    $quiet = ($this->stocked)(10, 90);
    ($this->sell)($quiet, 300, 1);
    ($this->minimum)($quiet, 10);
    $loud = ($this->stocked)(9, 90);
    ($this->minimum)($loud, 10);

    expect(($this->row)($quiet))->toMatchArray(['status' => 'safe', 'min_qty' => 10])
        ->and(($this->row)($loud)['status'])->toBe('critical');
});

it('marks products idle after 60 days without sales', function () {
    $idle = ($this->stocked)(5, 60);
    $new = ($this->stocked)(5, 59);
    $selling = ($this->stocked)(5, 60);
    ($this->sell)($selling, 1, 59);

    expect(($this->row)($idle)['status'])->toBe('idle')
        ->and(($this->row)($new)['status'])->toBe('safe')
        ->and(($this->row)($selling)['status'])->toBe('safe');
});

it('reports the last count, including matching counts, and whether movements exist', function () {
    $p = ($this->stocked)(5, 20);
    $never = Product::factory()->create();
    $this->postJson("{$this->url}/opnames", ['reason' => 'Cek', 'items' => [['product_id' => $p->id, 'counted_qty' => 5]]])
        ->assertCreated();

    expect(($this->row)($p)['last_counted_at'])->toBe(now()->toIso8601String())
        ->and(($this->row)($p)['has_movements'])->toBeTrue()
        ->and(($this->row)($never))->toMatchArray(['last_counted_at' => null, 'has_movements' => false, 'status' => 'empty']);
});

it('filters by status and keeps the counts of the other statuses', function () {
    $category = Category::factory()->create();
    $negative = ($this->stocked)(-1, 1, ['category_id' => $category->id]);
    ($this->stocked)(5, 1, ['category_id' => $category->id]);
    ($this->stocked)(-1, 1);

    $this->getJson("{$this->url}?status=attention&category_id={$category->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.product_id', $negative->id)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('meta.status_counts', [
            'negative' => 1, 'out' => 0, 'empty' => 0, 'critical' => 0, 'idle' => 0, 'safe' => 1,
        ]);
    $this->getJson("{$this->url}?status=critical")->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    $this->getJson("{$this->url}?status=foo&sort=bar")->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['status', 'sort']]]);
});

it('includes sub-categories when filtering by category', function () {
    $root = Category::factory()->create();
    $leaf = Category::factory()->create(['parent_id' => Category::factory()->create(['parent_id' => $root->id])->id]);
    $p = Product::factory()->create(['category_id' => $leaf->id]);
    Product::factory()->create();

    $this->getJson("{$this->url}?category_id={$root->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.product_id', $p->id);
});

it('sorts by urgency', function () {
    $safe = ($this->stocked)(500, 90, ['name' => 'A']);
    ($this->sell)($safe, 30, 1);
    $slowOut = ($this->stocked)(0, 90, ['name' => 'B']);
    ($this->sell)($slowOut, 1, 1);
    $fastOut = ($this->stocked)(0, 90, ['name' => 'C']);
    ($this->sell)($fastOut, 90, 1);
    $later = ($this->stocked)(6, 90, ['name' => 'D']);
    ($this->sell)($later, 30, 1);
    $soon = ($this->stocked)(2, 90, ['name' => 'E']);
    ($this->sell)($soon, 30, 1);
    $negative = ($this->stocked)(-1, 90, ['name' => 'F']);

    expect($this->getJson("{$this->url}?sort=urgent")->json('data.*.product_id'))
        ->toBe([$negative->id, $fastOut->id, $slowOut->id, $soon->id, $later->id, $safe->id]);
});

it('sorts by qty and by oldest count with never counted first', function () {
    $many = ($this->stocked)(9, 1, ['name' => 'A']);
    $few = ($this->stocked)(2, 1, ['name' => 'B']);
    $this->postJson("{$this->url}/opnames", ['reason' => 'Cek', 'items' => [['product_id' => $many->id, 'counted_qty' => 9]]])
        ->assertCreated();

    expect($this->getJson("{$this->url}?sort=qty")->json('data.*.product_id'))->toBe([$few->id, $many->id])
        ->and($this->getJson("{$this->url}?sort=last_counted")->json('data.*.product_id'))->toBe([$few->id, $many->id]);
});
