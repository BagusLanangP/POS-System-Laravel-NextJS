<?php

use App\DTOs\StockLine;
use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Services\StockService;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->outlet = Outlet::factory()->create();
    $this->product = Product::factory()->create();
    $this->service = app(StockService::class);
});

function balanceOf(Outlet $outlet, Product $product): ?StockBalance
{
    return StockBalance::query()
        ->where('outlet_id', $outlet->id)
        ->where('product_id', $product->id)
        ->first();
}

function seedBalance(Outlet $outlet, Product $product, int $qty, int $avg): void
{
    StockBalance::factory()->create([
        'outlet_id' => $outlet->id,
        'product_id' => $product->id,
        'qty' => $qty,
        'avg_cost' => $avg,
    ]);
}

it('applies a receive: updates qty, avg_cost and writes a movement with unit_cost', function () {
    seedBalance($this->outlet, $this->product, 10, 4000);

    $costs = $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Receive, 20, 4600),
    ], 'stock_receipt', 9);

    expect($costs)->toBe([$this->product->id => 4600]);

    $balance = balanceOf($this->outlet, $this->product);
    expect($balance->qty)->toBe(30)->and($balance->avg_cost)->toBe(4400);

    $movement = StockMovement::query()->sole();
    expect($movement->type)->toBe(StockMovementType::Receive)
        ->and($movement->qty_change)->toBe(20)
        ->and($movement->unit_cost)->toBe(4600)
        ->and($movement->reference_type)->toBe('stock_receipt')
        ->and($movement->reference_id)->toBe(9)
        ->and($movement->outlet_id)->toBe($this->outlet->id)
        ->and($movement->created_by)->toBe($this->user->id);
});

it('records a sale with the current avg_cost and leaves avg unchanged', function () {
    seedBalance($this->outlet, $this->product, 30, 4400);

    $costs = $this->service->recordSale($this->outlet->id, 77, [$this->product->id => 5]);

    expect($costs)->toBe([$this->product->id => 4400]);

    $movement = StockMovement::query()->sole();
    expect($movement->type)->toBe(StockMovementType::Sale)
        ->and($movement->qty_change)->toBe(-5)
        ->and($movement->unit_cost)->toBe(4400)
        ->and($movement->reference_type)->toBe('sale')
        ->and($movement->reference_id)->toBe(77);

    $balance = balanceOf($this->outlet, $this->product);
    expect($balance->qty)->toBe(25)->and($balance->avg_cost)->toBe(4400);
});

it('lets a sale drive stock negative', function () {
    seedBalance($this->outlet, $this->product, 0, 0);

    $costs = $this->service->recordSale($this->outlet->id, 77, [$this->product->id => 2]);

    expect($costs)->toBe([$this->product->id => 0])
        ->and(balanceOf($this->outlet, $this->product)->qty)->toBe(-2)
        ->and(StockMovement::query()->sole()->unit_cost)->toBe(0);
});

it('records a void with the original unit_cost', function () {
    seedBalance($this->outlet, $this->product, 25, 5000);

    $this->service->recordVoid($this->outlet->id, 77, [
        $this->product->id => ['qty' => 5, 'unit_cost' => 4400],
    ]);

    $movement = StockMovement::query()->sole();
    expect($movement->type)->toBe(StockMovementType::Void)
        ->and($movement->qty_change)->toBe(5)
        ->and($movement->unit_cost)->toBe(4400)
        ->and($movement->reference_type)->toBe('sale')
        ->and($movement->reference_id)->toBe(77);

    $balance = balanceOf($this->outlet, $this->product);
    expect($balance->qty)->toBe(30)->and($balance->avg_cost)->toBe(5000);
});

it('adjustment uses current avg_cost as unit_cost and requires a note', function () {
    seedBalance($this->outlet, $this->product, 10, 4000);

    $costs = $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Adjustment, -3),
    ], note: 'Selisih opname');

    expect($costs)->toBe([$this->product->id => 4000]);

    $movement = StockMovement::query()->sole();
    expect($movement->qty_change)->toBe(-3)
        ->and($movement->unit_cost)->toBe(4000)
        ->and($movement->note)->toBe('Selisih opname');

    $balance = balanceOf($this->outlet, $this->product);
    expect($balance->qty)->toBe(7)->and($balance->avg_cost)->toBe(4000);

    expect(fn () => $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Adjustment, 1),
    ]))->toThrow(QueryException::class);
});

it('creates a balance row for a product that has none', function () {
    expect(balanceOf($this->outlet, $this->product))->toBeNull();

    $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Initial, 12, 3000),
    ]);

    $balance = balanceOf($this->outlet, $this->product);
    expect($balance->qty)->toBe(12)->and($balance->avg_cost)->toBe(3000);
});

it('applies several lines for the same product in order', function () {
    $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Receive, 10, 4000),
        new StockLine($this->product->id, StockMovementType::Receive, 10, 5000),
    ]);

    $balance = balanceOf($this->outlet, $this->product);
    expect($balance->qty)->toBe(20)->and($balance->avg_cost)->toBe(4500)
        ->and(StockMovement::query()->count())->toBe(2);
});

it('rolls back every line when one line fails', function () {
    $second = Product::factory()->create();
    // Pastikan produk pertama ditulis lebih dulu (urutan product_id).
    [$first, $second] = $this->product->id < $second->id ? [$this->product, $second] : [$second, $this->product];
    seedBalance($this->outlet, $first, 10, 4000);

    expect(fn () => $this->service->apply($this->outlet->id, [
        new StockLine($first->id, StockMovementType::Receive, 20, 4600),
        new StockLine($second->id, StockMovementType::Adjustment, 2), // tanpa note → CHECK menolak
    ]))->toThrow(QueryException::class);

    $balance = balanceOf($this->outlet, $first);
    expect($balance->qty)->toBe(10)->and($balance->avg_cost)->toBe(4000)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('rejects an incoming line without unit_cost before writing anything', function (StockMovementType $type) {
    expect(fn () => $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Adjustment, 1),
        new StockLine($this->product->id, $type, 5),
    ], 'sale', 1, 'x'))->toThrow(InvalidArgumentException::class);

    expect(StockMovement::query()->count())->toBe(0)
        ->and(balanceOf($this->outlet, $this->product))->toBeNull();
})->with([StockMovementType::Receive, StockMovementType::Initial, StockMovementType::Void]);

it('refuses to write movements without an authenticated user', function () {
    auth()->logout();

    expect(fn () => $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Initial, 5, 1000),
    ]))->toThrow(LogicException::class);

    expect(StockMovement::query()->count())->toBe(0);
});

it('lists products that already have movements', function () {
    $other = Product::factory()->create();
    $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Initial, 5, 1000),
    ]);

    $repo = app(StockRepositoryInterface::class);

    expect($repo->productIdsWithMovements($this->outlet->id, [$this->product->id, $other->id]))
        ->toBe([$this->product->id])
        ->and($repo->productIdsWithMovements(Outlet::factory()->create()->id, [$this->product->id]))
        ->toBe([]);
});

it('rejects a line whose qty goes the wrong direction before writing anything', function (StockMovementType $type, int $qtyChange) {
    $unitCost = in_array($type, [StockMovementType::Initial, StockMovementType::Receive, StockMovementType::Void], true) ? 1000 : null;

    expect(fn () => $this->service->apply($this->outlet->id, [
        new StockLine($this->product->id, StockMovementType::Initial, 5, 1000),
        new StockLine($this->product->id, $type, $qtyChange, $unitCost),
    ], 'sale', 1, 'x'))->toThrow(InvalidArgumentException::class);

    expect(StockMovement::query()->count())->toBe(0)
        ->and(balanceOf($this->outlet, $this->product))->toBeNull();
})->with([
    'initial zero' => [StockMovementType::Initial, 0],
    'initial negative' => [StockMovementType::Initial, -1],
    'receive zero' => [StockMovementType::Receive, 0],
    'receive negative' => [StockMovementType::Receive, -1],
    'void zero' => [StockMovementType::Void, 0],
    'void negative' => [StockMovementType::Void, -1],
    'sale zero' => [StockMovementType::Sale, 0],
    'sale positive' => [StockMovementType::Sale, 1],
    'adjustment zero' => [StockMovementType::Adjustment, 0],
]);

it('recordSale rejects a non-positive qty before writing anything', function (int $qty) {
    expect(fn () => $this->service->recordSale($this->outlet->id, 1, [$this->product->id => $qty]))
        ->toThrow(InvalidArgumentException::class);

    expect(StockMovement::query()->count())->toBe(0)
        ->and(balanceOf($this->outlet, $this->product))->toBeNull();
})->with([0, -2]);

it('recordVoid rejects a non-positive qty before writing anything', function (int $qty) {
    expect(fn () => $this->service->recordVoid($this->outlet->id, 1, [
        $this->product->id => ['qty' => $qty, 'unit_cost' => 1000],
    ]))->toThrow(InvalidArgumentException::class);

    expect(StockMovement::query()->count())->toBe(0)
        ->and(balanceOf($this->outlet, $this->product))->toBeNull();
})->with([0, -2]);
