<?php

use App\DTOs\PaymentInput;
use App\DTOs\SaleItemInput;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\Shift;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-12-04 00:00:00 UTC'); // 08:00 WITA
    $this->outlet = Outlet::factory()->create(['timezone' => 'Asia/Makassar']);
    $this->cashier = User::factory()->role(Role::Cashier, $this->outlet)->create();
    Sanctum::actingAs($this->cashier);
});

it('marks a shift from a previous business day as stale', function () {
    // 22:00 WITA tanggal 3
    Shift::factory()->create([
        'outlet_id' => $this->outlet->id,
        'cashier_id' => $this->cashier->id,
        'opened_at' => Carbon::parse('2026-12-03 14:00:00 UTC'),
    ]);

    $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.stale', true);
});

it('does not mark a shift opened earlier today as stale', function () {
    Shift::factory()->create([
        'outlet_id' => $this->outlet->id,
        'cashier_id' => $this->cashier->id,
        'opened_at' => Carbon::parse('2026-12-03 16:30:00 UTC'), // 00:30 WITA tanggal 4
    ]);

    $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.stale', false);
});

it('summarizes sales per payment method for a shift', function () {
    $shift = Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $this->cashier->id, 'opening_cash' => 100000, 'expected_cash' => 100000]);
    $teh = Product::factory()->create();
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $teh->id, 'price' => 4000]);
    $sell = fn (PaymentMethod $method, int $amount, ?string $ref = null) => app(SaleService::class)->create(
        $this->cashier, (string) Str::uuid(), [new SaleItemInput($teh->id, 1)], [new PaymentInput($method, $amount, $ref)],
    );
    $sell(PaymentMethod::Cash, 5000);
    $sell(PaymentMethod::Cash, 4000);
    $sell(PaymentMethod::Qris, 4000, 'QR1');

    $this->getJson("/api/v1/shifts/{$shift->id}/summary")
        ->assertOk()
        ->assertJsonPath('message', 'Ringkasan shift.')
        ->assertJsonPath('data.sales_count', 3)
        // Hitung buta: angka uang tidak dikirim ke kasir selagi shift terbuka.
        ->assertJsonMissingPath('data.totals_by_method')
        ->assertJsonMissingPath('data.cash_in')
        ->assertJsonMissingPath('data.change_out')
        ->assertJsonPath('data.shift.id', $shift->id)
        ->assertJsonMissingPath('data.shift.expected_cash');

    actingAsRole(Role::Supervisor, $this->outlet);
    $this->getJson("/api/v1/shifts/{$shift->id}/summary")
        ->assertOk()
        ->assertJsonPath('data.totals_by_method.cash', 9000)
        ->assertJsonPath('data.totals_by_method.qris', 4000)
        ->assertJsonPath('data.totals_by_method.edc', 0)
        ->assertJsonPath('data.cash_in', 9000)
        ->assertJsonPath('data.change_out', 1000)
        ->assertJsonPath('data.shift.expected_cash', 108000);
});

it('lists open shifts of the outlet for a supervisor', function () {
    $mine = Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $this->cashier->id]);
    Shift::factory()->create(); // gerai lain
    Shift::factory()->create(['outlet_id' => $this->outlet->id, 'status' => 'closed', 'closed_at' => now(), 'counted_cash' => 0]);

    actingAsRole(Role::Supervisor, $this->outlet);

    $this->getJson('/api/v1/shifts?status=open')
        ->assertOk()
        ->assertJsonPath('message', 'Daftar shift.')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id)
        ->assertJsonPath('data.0.expected_cash', 100000);

    $this->getJson('/api/v1/shifts')->assertOk()->assertJsonCount(2, 'data');
});

it('forbids a cashier from listing shifts', function () {
    $this->getJson('/api/v1/shifts')->assertForbidden();
});

it('forbids viewing the summary of another cashier shift', function () {
    $other = Shift::factory()->create(['outlet_id' => $this->outlet->id]);

    $this->getJson("/api/v1/shifts/{$other->id}/summary")->assertForbidden();

    actingAsRole(Role::Supervisor, Outlet::factory()->create());
    $this->getJson("/api/v1/shifts/{$other->id}/summary")->assertForbidden();
});

it('counts voided sales separately in the shift summary', function () {
    $shift = Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $this->cashier->id]);
    $teh = Product::factory()->create();
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $teh->id, 'price' => 4000]);
    $sell = fn (int $amount) => app(SaleService::class)->create(
        $this->cashier, (string) Str::uuid(), [new SaleItemInput($teh->id, 1)], [new PaymentInput(PaymentMethod::Cash, $amount)],
    )->sale;
    $sell(5000);
    $voided = $sell(10000);
    User::factory()->role(Role::Supervisor, $this->outlet)->withPin('123456')->create(['username' => 'spv']);

    $this->postJson("/api/v1/sales/{$voided->id}/void", [
        'reason' => 'Batal beli', 'supervisor_username' => 'spv', 'supervisor_pin' => '123456',
    ])->assertOk();

    actingAsRole(Role::Supervisor, $this->outlet);
    $this->getJson("/api/v1/shifts/{$shift->id}/summary")
        ->assertOk()
        ->assertJsonPath('data.sales_count', 1)
        ->assertJsonPath('data.void_count', 1)
        ->assertJsonPath('data.totals_by_method.cash', 5000)
        ->assertJsonPath('data.change_out', 1000);
});
