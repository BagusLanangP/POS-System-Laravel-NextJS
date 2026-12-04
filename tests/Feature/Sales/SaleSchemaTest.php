<?php

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use Illuminate\Support\Str;

function makeRawSale(): Sale
{
    $shift = Shift::factory()->create();
    $product = Product::factory()->create();

    $sale = Sale::query()->create([
        'receipt_no' => 'T-20261204-00001',
        'client_uuid' => (string) Str::uuid(),
        'outlet_id' => $shift->outlet_id,
        'shift_id' => $shift->id,
        'cashier_id' => $shift->cashier_id,
        'business_date' => '2026-12-04',
        'subtotal' => 8000,
        'discount_total' => 0,
        'grand_total' => 8000,
        'paid_total' => 10000,
        'change_amount' => 2000,
        'status' => SaleStatus::Completed,
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'qty' => 2,
        'unit_price' => 4000,
        'discount_amount' => 0,
        'line_total' => 8000,
        'unit_cost' => 3600,
    ]);
    $sale->payments()->create(['method' => PaymentMethod::Cash, 'amount' => 10000]);

    return $sale;
}

it('keeps unit_cost out of serialized sale items', function () {
    makeRawSale();

    expect(SaleItem::query()->sole()->toArray())->not->toHaveKey('unit_cost')
        ->and(SaleItem::query()->sole()->unit_cost)->toBe(3600);
});

it('casts sale status and payment method to enums', function () {
    $sale = makeRawSale()->fresh(['payments']);

    expect($sale->status)->toBe(SaleStatus::Completed)
        ->and($sale->payments->first()->method)->toBe(PaymentMethod::Cash)
        ->and($sale->grand_total)->toBe(8000)
        ->and(PaymentMethod::Qris->label())->toBe('QRIS');
});
