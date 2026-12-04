<?php

use App\DTOs\PaymentInput;
use App\DTOs\SaleItemInput;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Exceptions\ClientUuidConflictException;
use App\Exceptions\NonCashOverpayException;
use App\Exceptions\PaymentInsufficientException;
use App\Exceptions\PriceNotSetException;
use App\Exceptions\ShiftNotOpenException;
use App\Exceptions\ShiftStaleException;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\SaleService;
use App\Services\ShiftService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // 14:00 WITA, 4 Desember 2026
    Carbon::setTestNow('2026-12-04 06:00:00 UTC');

    $this->outlet = Outlet::factory()->create(['code' => 'DPS01', 'timezone' => 'Asia/Makassar']);
    $this->cashier = User::factory()->role(Role::Cashier, $this->outlet)->create();
    Sanctum::actingAs($this->cashier);
    $this->shift = Shift::factory()->create([
        'outlet_id' => $this->outlet->id,
        'cashier_id' => $this->cashier->id,
        'opening_cash' => 100000,
        'expected_cash' => 100000,
    ]);

    $this->teh = Product::factory()->create(['name' => 'Teh Botol 450ml']);
    $this->gula = Product::factory()->create(['name' => 'Gula Pasir 1kg']);
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->teh->id, 'price' => 4000]);
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->gula->id, 'price' => 16500]);

    $this->sell = fn (array $items, array $payments, ?string $uuid = null, ?User $as = null) => app(SaleService::class)->create(
        $as ?? $this->cashier,
        $uuid ?? (string) Str::uuid(),
        array_map(fn (array $i) => new SaleItemInput($i[0]->id, $i[1], $i[2] ?? null), $items),
        array_map(fn (array $p) => new PaymentInput($p[0], $p[1], $p[2] ?? null), $payments),
    );
    $this->basket = [[$this->teh, 2], [$this->gula, 1]]; // 8000 + 16500 = 24500
});

it('creates a sale with server prices, receipt number and stock movements', function () {
    $result = ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]]);

    $sale = $result->sale;
    expect($result->created)->toBeTrue()
        ->and($sale->receipt_no)->toBe('DPS01-20261204-00001')
        ->and($sale->business_date->toDateString())->toBe('2026-12-04')
        ->and($sale->subtotal)->toBe(24500)
        ->and($sale->discount_total)->toBe(0)
        ->and($sale->grand_total)->toBe(24500)
        ->and($sale->paid_total)->toBe(50000)
        ->and($sale->change_amount)->toBe(25500)
        ->and($sale->shift_id)->toBe($this->shift->id);

    $items = SaleItem::query()->orderBy('product_id')->get();
    expect($items->pluck('line_total')->all())->toBe([8000, 16500])
        ->and($items->first()->product_name)->toBe('Teh Botol 450ml')
        ->and($items->first()->unit_price)->toBe(4000);

    $moves = StockMovement::query()->where('type', StockMovementType::Sale)->orderBy('product_id')->pluck('qty_change')->all();
    expect($moves)->toBe([-2, -1])
        ->and(($this->sell)($this->basket, [[PaymentMethod::Cash, 24500]])->sale->receipt_no)->toBe('DPS01-20261204-00002')
        ->and(AuditLog::query()->where('action', 'sale.created')->count())->toBe(2);
});

it('fills sale_items.unit_cost from the average cost', function () {
    StockBalance::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->teh->id, 'qty' => 10, 'avg_cost' => 3600]);

    ($this->sell)([[$this->teh, 1]], [[PaymentMethod::Cash, 4000]]);

    expect(SaleItem::query()->sole()->unit_cost)->toBe(3600);
});

it('sells even when stock is zero or negative', function () {
    StockBalance::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->teh->id, 'qty' => -3, 'avg_cost' => 0]);

    ($this->sell)([[$this->teh, 2]], [[PaymentMethod::Cash, 8000]]);

    expect(StockBalance::query()->where('product_id', $this->teh->id)->value('qty'))->toBe(-5);
});

it('adds net cash to the shift expected_cash', function () {
    ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]]);

    expect($this->shift->fresh()->expected_cash)->toBe(124500);
});

it('does not add non-cash payments to expected_cash', function () {
    ($this->sell)($this->basket, [[PaymentMethod::Qris, 24500, 'QR1']]);

    expect($this->shift->fresh()->expected_cash)->toBe(100000);
});

it('returns the existing sale for a repeated client_uuid', function () {
    $uuid = (string) Str::uuid();
    $first = ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]], $uuid);
    $second = ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]], $uuid);

    expect($second->created)->toBeFalse()
        ->and($second->sale->id)->toBe($first->sale->id)
        ->and(Sale::query()->count())->toBe(1)
        ->and(StockMovement::query()->count())->toBe(2)
        ->and($this->shift->fresh()->expected_cash)->toBe(124500);
});

it('rejects a client_uuid used by another cashier', function () {
    $uuid = (string) Str::uuid();
    ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]], $uuid);

    $other = User::factory()->role(Role::Cashier, $this->outlet)->create();
    Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $other->id]);

    ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]], $uuid, $other);
})->throws(ClientUuidConflictException::class);

it('merges duplicate product lines', function () {
    ($this->sell)([[$this->teh, 1], [$this->teh, 2]], [[PaymentMethod::Cash, 12000]]);

    $item = SaleItem::query()->sole();
    expect($item->qty)->toBe(3)
        ->and($item->line_total)->toBe(12000)
        ->and(StockMovement::query()->sole()->qty_change)->toBe(-3);
});

it('rejects insufficient payment', function () {
    expect(fn () => ($this->sell)($this->basket, [[PaymentMethod::Cash, 20000]]))
        ->toThrow(PaymentInsufficientException::class, 'Pembayaran kurang. Total Rp 24.500, dibayar Rp 20.000.');

    expect(Sale::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('rejects non-cash overpayment', function () {
    ($this->sell)($this->basket, [[PaymentMethod::Qris, 30000, 'QR1']]);
})->throws(NonCashOverpayException::class);

it('allows change only from the cash portion', function () {
    $sale = ($this->sell)($this->basket, [[PaymentMethod::Qris, 20000, 'QR1'], [PaymentMethod::Cash, 10000]])->sale;

    expect($sale->change_amount)->toBe(5500)
        ->and($sale->payments)->toHaveCount(2)
        ->and($this->shift->fresh()->expected_cash)->toBe(104500);
});

it('rejects a sale without an open shift', function () {
    $this->shift->delete();

    ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]]);
})->throws(ShiftNotOpenException::class);

it('rejects a sale after the shift was closed', function () {
    app(ShiftService::class)->close($this->cashier, $this->shift, 100000, null);

    expect(fn () => ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]]))->toThrow(ShiftNotOpenException::class);
    expect($this->shift->fresh()->expected_cash)->toBe(100000)
        ->and(Sale::query()->count())->toBe(0);
});

it('rejects a sale on a stale shift', function () {
    // 22:00 WITA tanggal 3, sekarang tanggal 4
    $this->shift->update(['opened_at' => Carbon::parse('2026-12-03 14:00:00 UTC')]);

    ($this->sell)($this->basket, [[PaymentMethod::Cash, 50000]]);
})->throws(ShiftStaleException::class);

it('rejects a product without a price with its id in the message', function () {
    $noPrice = Product::factory()->create();

    expect(fn () => ($this->sell)([[$noPrice, 1]], [[PaymentMethod::Cash, 50000]]))
        ->toThrow(PriceNotSetException::class, "Produk #{$noPrice->id}:");
});

it('stores the scanned barcode only when it belongs to the product', function () {
    ProductBarcode::factory()->create(['product_id' => $this->teh->id, 'barcode' => '8991111111111']);
    ProductBarcode::factory()->create(['product_id' => $this->gula->id, 'barcode' => '8992222222222']);

    ($this->sell)([[$this->teh, 1, '8991111111111'], [$this->gula, 1, '8991111111111']], [[PaymentMethod::Cash, 20500]]);

    $items = SaleItem::query()->orderBy('product_id')->get();
    expect($items[0]->barcode)->toBe('8991111111111')
        ->and($items[1]->barcode)->toBeNull();
});
