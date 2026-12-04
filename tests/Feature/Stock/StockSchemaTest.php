<?php

use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('rejects initial and receive movements without unit_cost', function (string $type) {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    $user = User::factory()->create();

    expect(fn () => DB::table('stock_movements')->insert([
        'outlet_id' => $outlet->id, 'product_id' => $product->id, 'type' => $type,
        'qty_change' => 5, 'created_by' => $user->id,
    ]))->toThrow(QueryException::class);
})->with(['initial', 'receive']);

it('rejects a negative unit_cost', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    $user = User::factory()->create();

    expect(fn () => DB::table('stock_movements')->insert([
        'outlet_id' => $outlet->id, 'product_id' => $product->id, 'type' => 'receive',
        'qty_change' => 5, 'unit_cost' => -1, 'created_by' => $user->id,
    ]))->toThrow(QueryException::class);
});

it('accepts a receive movement with unit_cost', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    $user = User::factory()->create();

    DB::table('stock_movements')->insert([
        'outlet_id' => $outlet->id, 'product_id' => $product->id, 'type' => 'receive',
        'qty_change' => 5, 'unit_cost' => 4000, 'created_by' => $user->id,
    ]);

    $movement = StockMovement::firstOrFail();

    expect($movement->type)->toBe(StockMovementType::Receive)
        ->and($movement->unit_cost)->toBe(4000)
        ->and($movement->product->is($product))->toBeTrue()
        ->and($movement->creator->is($user))->toBeTrue();
});

it('keeps stock receipts, opnames and opname items append-only', function (string $table) {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    $user = User::factory()->create();

    $opnameId = DB::table('stock_opnames')->insertGetId([
        'outlet_id' => $outlet->id, 'reason' => 'Opname bulanan', 'created_by' => $user->id,
    ]);
    DB::table('stock_opname_items')->insert([
        'opname_id' => $opnameId, 'product_id' => $product->id,
        'system_qty' => 10, 'counted_qty' => 8, 'difference' => -2,
    ]);
    DB::table('stock_receipts')->insert([
        'outlet_id' => $outlet->id, 'total_cost' => 20000, 'created_by' => $user->id,
    ]);

    $column = $table === 'stock_opname_items' ? 'counted_qty' : 'created_at';
    $value = $table === 'stock_opname_items' ? 9 : now();

    expect(fn () => DB::table($table)->update([$column => $value]))->toThrow(QueryException::class)
        ->and(fn () => DB::table($table)->delete())->toThrow(QueryException::class);
})->with(['stock_receipts', 'stock_opnames', 'stock_opname_items']);

it('rejects a negative counted_qty', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    $user = User::factory()->create();

    $opnameId = DB::table('stock_opnames')->insertGetId([
        'outlet_id' => $outlet->id, 'reason' => 'Opname bulanan', 'created_by' => $user->id,
    ]);

    expect(fn () => DB::table('stock_opname_items')->insert([
        'opname_id' => $opnameId, 'product_id' => $product->id,
        'system_qty' => 10, 'counted_qty' => -1, 'difference' => -11,
    ]))->toThrow(QueryException::class);
});

it('defaults avg_cost and sale_items.unit_cost to 0', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();

    DB::table('stock_balances')->insert([
        'outlet_id' => $outlet->id, 'product_id' => $product->id, 'qty' => 3,
    ]);

    expect(DB::table('stock_balances')->value('avg_cost'))->toBe(0)
        ->and(Schema::hasColumn('sale_items', 'unit_cost'))->toBeTrue();
});

it('builds a stock balance with the factory', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();

    $balance = StockBalance::factory()->for($outlet)->for($product)
        ->state(['qty' => 10, 'avg_cost' => 4000])->create();

    $fresh = StockBalance::where('outlet_id', $outlet->id)->where('product_id', $product->id)->firstOrFail();

    expect($balance->qty)->toBe(10)
        ->and($fresh->qty)->toBe(10)
        ->and($fresh->avg_cost)->toBe(4000)
        ->and($fresh->product->is($product))->toBeTrue();
});

it('links receipts to their movements and opnames to their items', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    $user = User::factory()->create();

    $receipt = StockReceipt::create([
        'outlet_id' => $outlet->id, 'total_cost' => 20000, 'created_by' => $user->id,
    ]);
    StockMovement::create([
        'outlet_id' => $outlet->id, 'product_id' => $product->id, 'type' => StockMovementType::Receive,
        'qty_change' => 5, 'unit_cost' => 4000, 'reference_type' => 'stock_receipt',
        'reference_id' => $receipt->id, 'created_by' => $user->id,
    ]);
    // Same id but a different reference type must not be picked up
    StockMovement::create([
        'outlet_id' => $outlet->id, 'product_id' => $product->id, 'type' => StockMovementType::Sale,
        'qty_change' => -1, 'reference_type' => 'sale',
        'reference_id' => $receipt->id, 'created_by' => $user->id,
    ]);

    $opname = StockOpname::create([
        'outlet_id' => $outlet->id, 'reason' => 'Opname bulanan', 'created_by' => $user->id,
    ]);
    $opname->items()->create([
        'product_id' => $product->id, 'system_qty' => 4, 'counted_qty' => 3, 'difference' => -1,
    ]);

    expect($receipt->movements)->toHaveCount(1)
        ->and($receipt->creator->is($user))->toBeTrue()
        ->and($opname->items)->toHaveCount(1)
        ->and($opname->items->first()->product->is($product))->toBeTrue()
        ->and($opname->creator->is($user))->toBeTrue();
});

it('updates only its own row when a stock balance is saved', function () {
    $outlet = Outlet::factory()->create();
    $product = Product::factory()->create();
    $other = StockBalance::factory()->for($outlet)->state(['qty' => 7])->create();

    $balance = StockBalance::factory()->for($outlet)->for($product)->state(['qty' => 10])->create();
    $balance->qty = 12;
    $balance->save();

    expect(StockBalance::where('product_id', $product->id)->value('qty'))->toBe(12)
        ->and(StockBalance::where('product_id', $other->product_id)->value('qty'))->toBe(7);
});
