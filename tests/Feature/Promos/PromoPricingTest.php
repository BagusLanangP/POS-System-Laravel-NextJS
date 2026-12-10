<?php

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Promo;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-12-10 06:00:00 UTC');

    $this->outlet = Outlet::factory()->create(['code' => 'DPS01', 'timezone' => 'Asia/Makassar']);
    $this->other = Outlet::factory()->create();
    $this->teh = Product::factory()->withBarcode('111')->pricedAt($this->outlet, 3500)->create();
    $this->cashier = User::factory()->role(Role::Cashier, $this->outlet)->create();
    Sanctum::actingAs($this->cashier);

    $this->promo = fn (array $attributes = []) => Promo::factory()->create([
        'product_id' => $this->teh->id,
        'outlet_id' => $this->outlet->id,
        'type' => 'percent',
        'value' => 15,
        ...$attributes,
    ]);
    $this->scan = fn () => $this->getJson('/api/v1/products/lookup?barcode=111')->assertOk();
});

it('shows the running promo on lookup, rounded half up per unit', function () {
    $promo = ($this->promo)();

    ($this->scan)()->assertJsonPath('data.price', 3500)->assertJsonPath('data.promo', [
        'id' => $promo->id,
        'type' => 'percent',
        'value' => 15,
        'discount_amount' => 525,
        'final_price' => 2975,
    ]);
});

it('never discounts more than the price', function () {
    ($this->promo)(['type' => 'nominal', 'value' => 5000]);

    ($this->scan)()->assertJsonPath('data.promo.discount_amount', 3500)->assertJsonPath('data.promo.final_price', 0);
});

it('prefers the outlet promo over the all-outlet promo', function () {
    ($this->promo)(['outlet_id' => null, 'value' => 50]);
    $local = ($this->promo)(['value' => 10]);

    ($this->scan)()->assertJsonPath('data.promo.id', $local->id)->assertJsonPath('data.promo.discount_amount', 350);
});

it('falls back to the all-outlet promo', function () {
    $global = ($this->promo)(['outlet_id' => null, 'value' => 50]);

    ($this->scan)()->assertJsonPath('data.promo.id', $global->id);
});

it('ignores promos that do not apply now or here', function (Closure $attributes) {
    ($this->promo)($attributes->call($this));

    ($this->scan)()->assertJsonPath('data.promo', null);
})->with([
    'not started' => [fn () => ['starts_at' => now()->addSecond()]],
    'just ended' => [fn () => ['ends_at' => now()]],
    'switched off' => [fn () => ['is_active' => false]],
    'another outlet' => [fn () => ['outlet_id' => $this->other->id]],
]);

it('starts exactly at starts_at', function () {
    ($this->promo)(['starts_at' => now()]);

    ($this->scan)()->assertJsonPath('data.promo.discount_amount', 525);
});

it('discounts the sale and stores the promo on the line', function () {
    $promo = ($this->promo)();
    $gula = Product::factory()->pricedAt($this->outlet, 16000)->create();
    Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $this->cashier->id, 'opening_cash' => 0, 'expected_cash' => 0]);

    $this->postJson('/api/v1/sales', [
        'client_uuid' => (string) Str::uuid(),
        'items' => [['product_id' => $this->teh->id, 'qty' => 3], ['product_id' => $gula->id, 'qty' => 1]],
        'payments' => [['method' => PaymentMethod::Cash->value, 'amount' => 30000]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.subtotal', 26500)
        ->assertJsonPath('data.discount_total', 1575)
        ->assertJsonPath('data.grand_total', 24925)
        ->assertJsonPath('data.change_amount', 5075);

    $line = SaleItem::query()->where('product_id', $this->teh->id)->sole();
    expect($line->promo_id)->toBe($promo->id)
        ->and($line->unit_price)->toBe(3500)
        ->and($line->discount_amount)->toBe(1575)
        ->and($line->line_total)->toBe(8925)
        ->and(SaleItem::query()->where('product_id', $gula->id)->value('promo_id'))->toBeNull()
        ->and(Shift::query()->sole()->expected_cash)->toBe(24925);
});
