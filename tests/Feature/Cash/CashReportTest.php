<?php

use App\Enums\Role;
use App\Models\CashCategory;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create(['timezone' => 'Asia/Makassar']);
    $this->cashier = User::factory()->role(Role::Cashier, $this->outlet)->create();
    $this->shift = Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $this->cashier->id]);
    Sanctum::actingAs($this->cashier);

    $record = function (string $direction, int $amount): int {
        $category = CashCategory::query()->where('direction', $direction)->where('name', 'Lainnya')->firstOrFail();

        return $this->postJson("/api/v1/shifts/{$this->shift->id}/cash-movements", [
            'client_uuid' => (string) Str::uuid(), 'category_id' => $category->id, 'amount' => $amount, 'note' => 'tes',
        ])->assertCreated()->json('data.id');
    };
    $record('out', 25000);
    $record('in', 5000);
    $this->postJson('/api/v1/cash-movements/'.$record('out', 99000).'/cancel', ['reason' => 'salah'])->assertOk();
});

it('adds cash movement totals to the shift summary without cancelled ones', function () {
    $this->getJson("/api/v1/shifts/{$this->shift->id}/summary")
        ->assertOk()
        ->assertJsonPath('data.other_cash_in', 5000)
        ->assertJsonPath('data.other_cash_out', 25000);
});

it('includes cash movements when computing the closing difference', function () {
    $this->postJson("/api/v1/shifts/{$this->shift->id}/close", ['counted_cash' => 80000])
        ->assertOk()
        ->assertJsonPath('data.expected_cash', 80000)
        ->assertJsonPath('data.difference', 0);
});

it('shows cash movement totals and details in the cashier report', function () {
    actingAsRole(Role::Supervisor, $this->outlet);
    $query = "outlet_id={$this->outlet->id}";

    $this->getJson("/api/v1/reports/daily-cashier?{$query}")
        ->assertOk()
        ->assertJsonPath('data.cashiers.0.movement_in', 5000)
        ->assertJsonPath('data.cashiers.0.movement_out', 25000)
        ->assertJsonPath('data.cashiers.0.movement_cancelled_count', 1);

    $this->getJson("/api/v1/reports/cash-movements?{$query}&cashier_id={$this->cashier->id}")
        ->assertOk()
        ->assertJsonCount(3, 'data.items')
        ->assertJsonPath('data.items.2.cancel_reason', 'salah')
        ->assertJsonPath('data.items.0.cashier.id', $this->cashier->id);

    $this->getJson("/api/v1/reports/cash-movements?{$query}&date=2020-01-01")->assertOk()->assertJsonCount(0, 'data.items');
});

it('forbids a cashier from the cash movement report', function () {
    $this->getJson("/api/v1/reports/cash-movements?outlet_id={$this->outlet->id}")->assertForbidden();
});
