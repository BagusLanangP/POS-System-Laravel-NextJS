<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-12-04 06:00:00 UTC');
    $this->outlet = Outlet::factory()->create(['code' => 'DPS01', 'name' => 'Minimarket Sanur', 'timezone' => 'Asia/Makassar']);
    $this->teh = Product::factory()->create(['name' => 'Teh Botol 450ml']);
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->teh->id, 'price' => 4000]);

    $this->cashierWithShift = function (?Outlet $outlet = null): User {
        $outlet ??= $this->outlet;
        $user = User::factory()->role(Role::Cashier, $outlet)->create();
        Shift::factory()->create(['outlet_id' => $outlet->id, 'cashier_id' => $user->id]);
        Sanctum::actingAs($user);

        return $user;
    };
    $this->payload = fn (array $overrides = []) => array_replace_recursive([
        'client_uuid' => (string) Str::uuid(),
        'items' => [['product_id' => $this->teh->id, 'qty' => 2]],
        'payments' => [['method' => 'cash', 'amount' => 10000]],
    ], $overrides);
});

it('creates a sale over HTTP and returns the receipt payload', function () {
    $cashier = ($this->cashierWithShift)();

    $response = $this->postJson('/api/v1/sales', ($this->payload)())
        ->assertCreated()
        ->assertJsonPath('message', 'Transaksi disimpan.')
        ->assertJsonPath('data.receipt_no', 'DPS01-20261204-00001')
        ->assertJsonPath('data.business_date', '2026-12-04')
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.outlet.name', 'Minimarket Sanur')
        ->assertJsonPath('data.outlet.timezone', 'Asia/Makassar')
        ->assertJsonPath('data.cashier.id', $cashier->id)
        ->assertJsonPath('data.items.0.product_name', 'Teh Botol 450ml')
        ->assertJsonPath('data.items.0.qty', 2)
        ->assertJsonPath('data.items.0.unit_price', 4000)
        ->assertJsonPath('data.items.0.line_total', 8000)
        ->assertJsonPath('data.grand_total', 8000)
        ->assertJsonPath('data.change_amount', 2000)
        ->assertJsonPath('data.payments.0.method', 'cash')
        ->assertJsonMissingPath('data.items.0.unit_cost');

    expect(json_encode($response->json()))->not->toContain('unit_cost');
});

it('returns 200 with the same sale when the client_uuid is replayed', function () {
    ($this->cashierWithShift)();
    $payload = ($this->payload)();

    $id = $this->postJson('/api/v1/sales', $payload)->assertCreated()->json('data.id');

    $this->postJson('/api/v1/sales', $payload)
        ->assertOk()
        ->assertJsonPath('message', 'Transaksi sudah tersimpan.')
        ->assertJsonPath('data.id', $id);

    expect(Sale::query()->count())->toBe(1);
});

it('ignores price fields sent by the client', function () {
    ($this->cashierWithShift)();

    $this->postJson('/api/v1/sales', ($this->payload)([
        'items' => [['product_id' => $this->teh->id, 'qty' => 2, 'price' => 1, 'unit_price' => 1]],
        'grand_total' => 2,
    ]))
        ->assertCreated()
        ->assertJsonPath('data.items.0.line_total', 8000)
        ->assertJsonPath('data.grand_total', 8000);
});

it('validates payment references for non-cash methods', function () {
    ($this->cashierWithShift)();

    $this->postJson('/api/v1/sales', ($this->payload)(['payments' => [['method' => 'qris', 'amount' => 8000]]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payments.0.reference_no', 'error.errors');
});

it('validates item quantity and count limits', function () {
    ($this->cashierWithShift)();

    $this->postJson('/api/v1/sales', ($this->payload)(['items' => [['product_id' => $this->teh->id, 'qty' => 10000]]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.qty', 'error.errors');

    $this->postJson('/api/v1/sales', ['client_uuid' => 'bukan-uuid', 'items' => [], 'payments' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['client_uuid', 'items', 'payments'], 'error.errors');
});

it('forbids non-cashiers from selling', function () {
    actingAsRole(Role::Supervisor, $this->outlet);

    $this->postJson('/api/v1/sales', ($this->payload)())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'SELLING_NOT_ALLOWED');
});

it('lists only the cashier own sales of the current shift', function () {
    ($this->cashierWithShift)();
    $mine = $this->postJson('/api/v1/sales', ($this->payload)())->json('data.id');

    ($this->cashierWithShift)();
    $this->postJson('/api/v1/sales', ($this->payload)());

    $other = Sale::query()->whereKeyNot($mine)->value('id');
    $this->getJson('/api/v1/sales')
        ->assertOk()
        ->assertJsonPath('message', 'Daftar transaksi.')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $other)
        ->assertJsonPath('meta.total', 1);
});

it('lets a supervisor view sales of their outlet but not other outlets', function () {
    ($this->cashierWithShift)();
    $id = $this->postJson('/api/v1/sales', ($this->payload)())->json('data.id');

    actingAsRole(Role::Supervisor, $this->outlet);
    $this->getJson("/api/v1/sales/{$id}")
        ->assertOk()
        ->assertJsonPath('message', 'Detail transaksi.')
        ->assertJsonPath('data.items.0.product_name', 'Teh Botol 450ml');
    $this->getJson('/api/v1/sales')->assertOk()->assertJsonCount(1, 'data');

    actingAsRole(Role::Supervisor, Outlet::factory()->create());
    $this->getJson("/api/v1/sales/{$id}")->assertForbidden();
    $this->getJson('/api/v1/sales')->assertOk()->assertJsonCount(0, 'data');
});

it('hides another cashier sale detail from a cashier', function () {
    ($this->cashierWithShift)();
    $id = $this->postJson('/api/v1/sales', ($this->payload)())->json('data.id');

    ($this->cashierWithShift)();
    $this->getJson("/api/v1/sales/{$id}")->assertForbidden();
});
