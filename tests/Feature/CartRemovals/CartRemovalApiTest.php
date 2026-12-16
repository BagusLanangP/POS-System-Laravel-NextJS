<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CartRemoval;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-12-10 06:00:00 UTC'); // 14:00 WITA
    $this->outlet = Outlet::factory()->create(['code' => 'DPS01', 'timezone' => 'Asia/Makassar']);
    $this->teh = Product::factory()->create(['name' => 'Teh Botol 450ml']);
    $this->roti = Product::factory()->create(['name' => 'Roti Tawar']);
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->teh->id, 'price' => 4000]);
    OutletPrice::factory()->create(['outlet_id' => $this->outlet->id, 'product_id' => $this->roti->id, 'price' => 15000]);

    $this->cashier = User::factory()->role(Role::Cashier, $this->outlet)->create(['name' => 'Ani']);
    $this->shift = Shift::factory()->create([
        'outlet_id' => $this->outlet->id,
        'cashier_id' => $this->cashier->id,
        'opened_at' => now()->subHours(4),
    ]);

    $this->event = fn (array $overrides = []): array => [
        'client_uuid' => (string) Str::uuid(),
        'product_id' => $this->teh->id,
        'qty' => 1,
        'kind' => 'line_removed',
        'occurred_at' => now()->subMinute()->toIso8601String(),
        ...$overrides,
    ];
    $this->send = fn (array $events, ?int $shiftId = null) => $this->postJson('/api/v1/cart-removals', [
        'shift_id' => $shiftId ?? $this->shift->id,
        'events' => $events,
    ]);
});

it('records removals with the value computed by the server', function () {
    Sanctum::actingAs($this->cashier);
    Promo::factory()->create(['product_id' => $this->teh->id, 'type' => 'nominal', 'value' => 500]);

    ($this->send)([
        ($this->event)(['qty' => 2, 'kind' => 'qty_reduced', 'unit_price' => 1, 'line_value' => 1]),
        ($this->event)(['product_id' => $this->roti->id]),
    ])->assertOk()->assertJsonPath('data.recorded', 2);

    $teh = CartRemoval::query()->where('product_id', $this->teh->id)->sole();
    expect($teh->kind->value)->toBe('qty_reduced')
        ->and($teh->unit_price)->toBe(4000)
        ->and($teh->unit_discount)->toBe(500)
        ->and($teh->line_value)->toBe(7000)
        ->and($teh->business_date->toDateString())->toBe('2026-12-10')
        ->and($teh->cashier_id)->toBe($this->cashier->id)
        ->and(CartRemoval::query()->where('product_id', $this->roti->id)->value('line_value'))->toBe(15000);
});

it('ignores events that were already recorded', function () {
    Sanctum::actingAs($this->cashier);
    $event = ($this->event)();

    ($this->send)([$event])->assertJsonPath('data.recorded', 1);
    ($this->send)([$event, ($this->event)()])->assertJsonPath('data.recorded', 1);

    expect(CartRemoval::query()->count())->toBe(2);
});

it('logs a whole-cart cancellation once in the activity log', function () {
    Sanctum::actingAs($this->cashier);
    $batch = (string) Str::uuid();
    $events = [
        ($this->event)(['kind' => 'cart_cancelled', 'batch_uuid' => $batch, 'reason' => 'insufficient_money', 'qty' => 3]),
        ($this->event)(['kind' => 'cart_cancelled', 'batch_uuid' => $batch, 'reason' => 'insufficient_money', 'product_id' => $this->roti->id]),
    ];

    ($this->send)($events)->assertJsonPath('data.recorded', 2);
    ($this->send)($events)->assertJsonPath('data.recorded', 0);

    $log = AuditLog::query()->where('action', 'sale.cancelled')->sole();
    expect($log->user_id)->toBe($this->cashier->id)
        ->and($log->subject_id)->toBe($this->shift->id)
        ->and($log->payload)->toMatchArray([
            'batch_uuid' => $batch,
            'reason' => 'insufficient_money',
            'item_count' => 2,
            'qty_total' => 4,
            'value' => 27000,
        ]);
});

it('accepts queued events for the cashier own closed shift', function () {
    Sanctum::actingAs($this->cashier);
    $this->shift->update(['status' => 'closed', 'closed_at' => now(), 'counted_cash' => 100000]);

    ($this->send)([($this->event)()])->assertOk()->assertJsonPath('data.recorded', 1);
});

it('clamps the client clock to the shift window', function () {
    Sanctum::actingAs($this->cashier);

    ($this->send)([
        ($this->event)(['occurred_at' => '2020-01-01T00:00:00Z']),
        ($this->event)(['occurred_at' => '2030-01-01T00:00:00Z']),
    ])->assertOk();

    $times = CartRemoval::query()->orderBy('occurred_at')->pluck('occurred_at');
    expect($times[0]->equalTo($this->shift->opened_at))->toBeTrue()
        ->and($times[1]->equalTo(now()))->toBeTrue();
});

it('rejects another cashier shift and non-cashiers', function () {
    $other = User::factory()->role(Role::Cashier, $this->outlet)->create();
    Sanctum::actingAs($other);
    ($this->send)([($this->event)()])->assertForbidden();

    actingAsRole(Role::Supervisor, $this->outlet);
    ($this->send)([($this->event)()])->assertForbidden();

    expect(CartRemoval::query()->count())->toBe(0);
});

it('validates the batch and reason rules', function () {
    Sanctum::actingAs($this->cashier);

    ($this->send)([
        ($this->event)(['kind' => 'cart_cancelled']),
        ($this->event)(['reason' => 'input_error']),
        ($this->event)(['batch_uuid' => (string) Str::uuid()]),
        ($this->event)(['qty' => 0]),
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'events.0.batch_uuid',
        'events.1.reason',
        'events.2.batch_uuid',
        'events.3.qty',
    ], 'error.errors');
});

it('keeps cart removals append-only', function () {
    Sanctum::actingAs($this->cashier);
    ($this->send)([($this->event)()]);

    // Savepoint supaya error pertama tidak membatalkan transaksi tes.
    expect(fn () => DB::transaction(fn () => DB::table('cart_removals')->update(['qty' => 9])))->toThrow(Exception::class, 'append-only');
    expect(fn () => DB::transaction(fn () => DB::table('cart_removals')->delete()))->toThrow(Exception::class, 'append-only');
});

it('adds removal totals to the shift summary and the daily cashier report', function () {
    Sanctum::actingAs($this->cashier);
    $batch = (string) Str::uuid();
    ($this->send)([
        ($this->event)(['qty' => 2]),
        ($this->event)(['kind' => 'cart_cancelled', 'batch_uuid' => $batch, 'product_id' => $this->roti->id]),
    ]);

    $this->getJson("/api/v1/shifts/{$this->shift->id}/summary")
        ->assertOk()
        ->assertJsonPath('data.removal_count', 1)
        ->assertJsonPath('data.cancel_count', 1)
        ->assertJsonPath('data.removal_total', 23000);

    actingAsRole(Role::StoreHead, $this->outlet);

    $this->getJson('/api/v1/reports/daily-cashier?date=2026-12-10')
        ->assertOk()
        ->assertJsonPath('data.cashiers.0.cashier.name', 'Ani')
        ->assertJsonPath('data.cashiers.0.sales_count', 0)
        ->assertJsonPath('data.cashiers.0.removal_count', 1)
        ->assertJsonPath('data.cashiers.0.cancel_count', 1)
        ->assertJsonPath('data.cashiers.0.removal_total', 23000);

    $this->getJson("/api/v1/reports/cart-removals?date=2026-12-10&cashier_id={$this->cashier->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.items.0.product.name', fn ($name) => in_array($name, ['Teh Botol 450ml', 'Roti Tawar'], true))
        ->assertJsonPath('data.items.0.cashier.name', 'Ani');
});

it('hides the removal report from cashiers', function () {
    Sanctum::actingAs($this->cashier);

    $this->getJson('/api/v1/reports/cart-removals')->assertForbidden();
});
