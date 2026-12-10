<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-12-04 06:00:00 UTC');
    $this->outlet = Outlet::factory()->create(['code' => 'DPS01', 'timezone' => 'Asia/Makassar']);
    $this->teh = Product::factory()->create(['name' => 'Teh Botol 450ml']);
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->teh->id, 'price' => 4000]);
    StockBalance::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->teh->id, 'qty' => 10, 'avg_cost' => 3600]);

    $this->supervisor = User::factory()->role(Role::Supervisor, $this->outlet)->withPin('123456')->create(['username' => 'spv']);
    $this->cashier = User::factory()->role(Role::Cashier, $this->outlet)->create();
    $this->shift = Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $this->cashier->id]);

    $this->sell = function (array $payments = [['method' => 'cash', 'amount' => 10000]]): Sale {
        Sanctum::actingAs($this->cashier);
        $id = $this->postJson('/api/v1/sales', [
            'client_uuid' => (string) Str::uuid(),
            'items' => [['product_id' => $this->teh->id, 'qty' => 2]],
            'payments' => $payments,
        ])->assertCreated()->json('data.id');

        return Sale::query()->findOrFail($id);
    };
    $this->voidBody = fn (array $overrides = []) => array_replace([
        'reason' => 'Salah scan barang',
        'supervisor_username' => 'spv',
        'supervisor_pin' => '123456',
    ], $overrides);
    $this->stockQty = fn (): int => StockBalance::query()->where('product_id', $this->teh->id)->value('qty');
    $this->expectedCash = fn (): int => $this->shift->fresh()->expected_cash;
});

it('voids a sale, returns stock and corrects expected cash', function () {
    $sale = ($this->sell)();
    expect(($this->stockQty)())->toBe(8)->and(($this->expectedCash)())->toBe(108000);

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())
        ->assertOk()
        ->assertJsonPath('message', 'Transaksi dibatalkan.')
        ->assertJsonPath('data.status', 'voided')
        ->assertJsonPath('data.void.reason', 'Salah scan barang')
        ->assertJsonPath('data.void.voided_by.id', $this->cashier->id)
        ->assertJsonPath('data.void.approved_by.id', $this->supervisor->id);

    expect(($this->stockQty)())->toBe(10)
        ->and(($this->expectedCash)())->toBe(100000);

    $movement = StockMovement::query()->where('type', 'void')->sole();
    expect($movement->qty_change)->toBe(2)
        ->and($movement->unit_cost)->toBe(3600)
        ->and($movement->reference_id)->toBe($sale->id);

    expect(AuditLog::query()->where('action', 'sale.voided')->where('subject_id', $sale->id)->exists())->toBeTrue();
});

it('corrects expected cash by net cash only for mixed payments', function () {
    $sale = ($this->sell)([
        ['method' => 'cash', 'amount' => 5000],
        ['method' => 'qris', 'amount' => 4000, 'reference_no' => 'QR-1'],
    ]);
    expect(($this->expectedCash)())->toBe(104000);

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())->assertOk();

    expect(($this->expectedCash)())->toBe(100000);
});

it('rejects a second void with SALE_ALREADY_VOIDED', function () {
    $sale = ($this->sell)();
    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())->assertOk();

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'SALE_ALREADY_VOIDED');

    expect(($this->stockQty)())->toBe(10)
        ->and(($this->expectedCash)())->toBe(100000)
        ->and(StockMovement::query()->where('type', 'void')->count())->toBe(1);
});

it('rejects bad supervisor credentials with one generic error', function (Closure $setup) {
    $sale = ($this->sell)();
    $body = $setup->call($this);

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)($body))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VOID_AUTH_FAILED')
        ->assertJsonPath('message', 'Otorisasi supervisor gagal.');

    expect($sale->fresh()->status->value)->toBe('completed')
        ->and(($this->stockQty)())->toBe(8);

    $audit = AuditLog::query()->where('action', 'void.pin_failed')->sole();
    expect($audit->subject_id)->toBe($sale->id)
        ->and(json_encode($audit->payload))->not->toContain('123456')
        ->and(json_encode($audit->payload))->not->toContain('999999');
})->with([
    'unknown username' => [fn () => ['supervisor_username' => 'tidakada']],
    'wrong PIN' => [fn () => ['supervisor_pin' => '999999']],
    'cashier role' => [function () {
        User::factory()->role(Role::Cashier, $this->outlet)->withPin('123456')->create(['username' => 'kasir2']);

        return ['supervisor_username' => 'kasir2'];
    }],
    'inactive supervisor' => [function () {
        $this->supervisor->update(['is_active' => false]);

        return [];
    }],
    'supervisor of another outlet' => [function () {
        User::factory()->role(Role::Supervisor, Outlet::factory()->create())->withPin('123456')->create(['username' => 'spv2']);

        return ['supervisor_username' => 'spv2'];
    }],
    'supervisor without PIN' => [function () {
        User::factory()->role(Role::StoreHead, $this->outlet)->create(['username' => 'kepala']);

        return ['supervisor_username' => 'kepala'];
    }],
]);

it('lets a store head approve a void', function () {
    User::factory()->role(Role::StoreHead, $this->outlet)->withPin('4321')->create(['username' => 'kepala']);
    $sale = ($this->sell)();

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)(['supervisor_username' => 'kepala', 'supervisor_pin' => '4321']))
        ->assertOk();
});

it('locks the supervisor PIN after 5 failures', function () {
    $sale = ($this->sell)();

    foreach (range(1, 5) as $_) {
        $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)(['supervisor_pin' => '999999']))
            ->assertJsonPath('error.code', 'VOID_AUTH_FAILED');
    }

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'VOID_PIN_LOCKED');

    expect($sale->fresh()->status->value)->toBe('completed');

    RateLimiter::clear('void-pin:spv');
    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())->assertOk();
});

it('only the cashier who made the sale can void it', function (Role $role) {
    $sale = ($this->sell)();
    Sanctum::actingAs(User::factory()->role($role, $this->outlet)->create());

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'VOID_NOT_ALLOWED');
})->with([Role::Cashier, Role::Supervisor, Role::StoreHead]);

it('rejects voids after the shift was closed', function () {
    $sale = ($this->sell)();
    $this->postJson("/api/v1/shifts/{$this->shift->id}/close", ['counted_cash' => 108000])->assertOk();

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VOID_WINDOW_CLOSED');
});

it('rejects voids on a stale shift from yesterday', function () {
    $sale = ($this->sell)();
    Carbon::setTestNow('2026-12-05 06:00:00 UTC');

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VOID_WINDOW_CLOSED');

    expect(($this->stockQty)())->toBe(8);
});

it('validates the void body', function () {
    $sale = ($this->sell)();

    $this->postJson("/api/v1/sales/{$sale->id}/void", ['reason' => 'ab'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason', 'supervisor_username', 'supervisor_pin'], 'error.errors');
});

it('shows void info on the sale detail', function () {
    $sale = ($this->sell)();
    $this->getJson("/api/v1/sales/{$sale->id}")->assertOk()->assertJsonPath('data.void', null);

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)())->assertOk();

    $this->getJson("/api/v1/sales/{$sale->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'voided')
        ->assertJsonPath('data.void.voided_by.id', $this->cashier->id)
        ->assertJsonPath('data.void.approved_by.name', $this->supervisor->name);

    $this->getJson('/api/v1/sales')->assertOk()->assertJsonPath('data.0.void.reason', 'Salah scan barang');
});

it('locks unknown usernames the same way so real ones cannot be told apart', function () {
    $sale = ($this->sell)();

    foreach (range(1, 5) as $_) {
        $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)(['supervisor_username' => 'tidakada']))
            ->assertJsonPath('error.code', 'VOID_AUTH_FAILED');
    }

    $this->postJson("/api/v1/sales/{$sale->id}/void", ($this->voidBody)(['supervisor_username' => 'TidakAda']))
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'VOID_PIN_LOCKED');
});
