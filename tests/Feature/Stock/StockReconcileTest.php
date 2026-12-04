<?php

use App\DTOs\StockLine;
use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->outlet = Outlet::factory()->create(['code' => 'GRA01']);
    $this->product = Product::factory()->create(['sku' => 'SKU-RCN-1']);
});

function receiveStock(Outlet $outlet, Product $product, int $qty): void
{
    app(StockService::class)->apply($outlet->id, [
        new StockLine($product->id, StockMovementType::Receive, $qty, 1000),
    ], 'stock_receipt', 1);
}

function reconcileQty(Outlet $outlet, Product $product): ?int
{
    return StockBalance::query()
        ->where('outlet_id', $outlet->id)
        ->where('product_id', $product->id)
        ->value('qty');
}

it('reports balances that differ from the ledger without changing them', function () {
    receiveStock($this->outlet, $this->product, 10);
    DB::table('stock_balances')->update(['qty' => 7]);

    $this->artisan('stock:reconcile')
        ->expectsTable(
            ['Gerai', 'SKU', 'Saldo', 'Ledger', 'Selisih'],
            [['GRA01', 'SKU-RCN-1', 7, 10, 3]],
        )
        ->expectsOutputToContain('Jalankan dengan --fix untuk menyamakan saldo dengan ledger.')
        ->assertExitCode(0);

    expect(reconcileQty($this->outlet, $this->product))->toBe(7)
        ->and(AuditLog::query()->where('action', 'stock.reconciled')->count())->toBe(0);
});

it('fixes balances with --fix and audits it', function () {
    receiveStock($this->outlet, $this->product, 10);
    DB::table('stock_balances')->update(['qty' => 7, 'avg_cost' => 1234]);

    $this->artisan('stock:reconcile', ['--fix' => true])->assertExitCode(0);

    $balance = StockBalance::query()->where('outlet_id', $this->outlet->id)->sole();
    expect($balance->qty)->toBe(10)->and($balance->avg_cost)->toBe(1234);

    $audit = AuditLog::query()->where('action', 'stock.reconciled')->sole();
    expect($audit->subject_type)->toBe('outlet')
        ->and($audit->subject_id)->toBe($this->outlet->id)
        ->and($audit->payload)->toEqual([
            'outlet_id' => $this->outlet->id,
            'product_id' => $this->product->id,
            'old_qty' => 7,
            'new_qty' => 10,
        ]);

    $this->artisan('stock:reconcile')
        ->expectsOutputToContain('Semua saldo cocok dengan ledger.')
        ->assertExitCode(0);
});

it('says everything matches when nothing differs', function () {
    receiveStock($this->outlet, $this->product, 10);

    $this->artisan('stock:reconcile')
        ->expectsOutputToContain('Semua saldo cocok dengan ledger.')
        ->assertExitCode(0);
});

it('detects a ledger without a balance row and inserts it with --fix', function () {
    receiveStock($this->outlet, $this->product, 5);
    DB::table('stock_balances')->delete();

    $this->artisan('stock:reconcile')
        ->expectsTable(
            ['Gerai', 'SKU', 'Saldo', 'Ledger', 'Selisih'],
            [['GRA01', 'SKU-RCN-1', 0, 5, 5]],
        )
        ->assertExitCode(0);
    expect(reconcileQty($this->outlet, $this->product))->toBeNull();

    $this->artisan('stock:reconcile', ['--fix' => true])->assertExitCode(0);

    $balance = StockBalance::query()->where('outlet_id', $this->outlet->id)->sole();
    expect($balance->qty)->toBe(5)->and($balance->avg_cost)->toBe(0);
});

it('detects a non-zero balance without any movements', function () {
    StockBalance::factory()->create([
        'outlet_id' => $this->outlet->id,
        'product_id' => $this->product->id,
        'qty' => 4,
        'avg_cost' => 500,
    ]);

    $this->artisan('stock:reconcile', ['--fix' => true])->assertExitCode(0);

    expect(reconcileQty($this->outlet, $this->product))->toBe(0)
        ->and(AuditLog::query()->where('action', 'stock.reconciled')->sole()->payload)
        ->toMatchArray(['old_qty' => 4, 'new_qty' => 0]);
});

it('limits the check to one outlet with --outlet', function () {
    $other = Outlet::factory()->create(['code' => 'OTH01']);
    receiveStock($this->outlet, $this->product, 10);
    receiveStock($other, $this->product, 10);
    DB::table('stock_balances')->update(['qty' => 7]);

    $this->artisan('stock:reconcile', ['--outlet' => $this->outlet->id, '--fix' => true])
        ->assertExitCode(0);

    expect(reconcileQty($this->outlet, $this->product))->toBe(10)
        ->and(reconcileQty($other, $this->product))->toBe(7);
});

it('rejects an unknown outlet', function () {
    $this->artisan('stock:reconcile', ['--outlet' => 999999])
        ->expectsOutputToContain('Gerai tidak ditemukan.')
        ->assertExitCode(1);
});
