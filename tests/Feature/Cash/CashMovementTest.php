<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CashCategory;
use App\Models\CashMovement;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create(['timezone' => 'Asia/Makassar']);
    $this->cashier = User::factory()->role(Role::Cashier, $this->outlet)->create();
    $this->shift = Shift::factory()->create(['outlet_id' => $this->outlet->id, 'cashier_id' => $this->cashier->id, 'opening_cash' => 500000, 'expected_cash' => 500000]);
    $this->out = CashCategory::query()->where('direction', 'out')->where('name', 'Belanja barang')->firstOrFail();
    $this->in = CashCategory::query()->where('direction', 'in')->where('name', 'Tambah uang receh')->firstOrFail();
    $this->url = "/api/v1/shifts/{$this->shift->id}/cash-movements";
    $this->body = fn (array $over = []) => [
        'client_uuid' => (string) Str::uuid(), 'category_id' => $this->out->id, 'amount' => 40000, 'note' => 'Galon 2', ...$over,
    ];
    Sanctum::actingAs($this->cashier);
});

it('records cash out and in and moves expected_cash', function () {
    $this->postJson($this->url, ($this->body)())
        ->assertCreated()
        ->assertJsonPath('data.direction', 'out')
        ->assertJsonPath('data.amount', 40000)
        ->assertJsonPath('data.category.name', 'Belanja barang')
        ->assertJsonPath('data.cancelled_at', null);
    $this->postJson($this->url, ($this->body)(['category_id' => $this->in->id, 'amount' => 10000]))->assertCreated();

    expect($this->shift->refresh()->expected_cash)->toBe(470000)
        ->and(AuditLog::query()->where('action', 'cash.recorded')->count())->toBe(2);
    $this->getJson($this->url)->assertOk()->assertJsonCount(2, 'data');
});

it('accepts an amount larger than the drawer so the blind count cannot be probed', function () {
    $this->postJson($this->url, ($this->body)(['amount' => 900000]))->assertCreated();

    expect($this->shift->refresh()->expected_cash)->toBe(-400000);
});

it('records a resent request only once and rejects a reused uuid with other content', function () {
    $body = ($this->body)();
    $first = $this->postJson($this->url, $body)->assertCreated()->json('data.id');
    $this->postJson($this->url, $body)->assertOk()->assertJsonPath('data.id', $first);

    $this->postJson($this->url, [...$body, 'amount' => 50000])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CLIENT_UUID_CONFLICT');

    expect(CashMovement::query()->count())->toBe(1)
        ->and($this->shift->refresh()->expected_cash)->toBe(460000);
});

it('validates the input', function (array $over, string $field) {
    $this->postJson($this->url, ($this->body)($over))
        ->assertUnprocessable()
        ->assertJsonPath("error.errors.{$field}.0", fn ($message) => $message !== null);
    expect(CashMovement::query()->count())->toBe(0);
})->with([
    [['amount' => 0], 'amount'],
    [['amount' => -5000], 'amount'],
    [['note' => '   '], 'note'],
    [['category_id' => 999999], 'category_id'],
]);

it('rejects an inactive category but keeps showing old records', function () {
    $this->postJson($this->url, ($this->body)())->assertCreated();
    $this->out->update(['is_active' => false]);

    $this->postJson($this->url, ($this->body)())->assertUnprocessable();
    $this->getJson($this->url)->assertJsonCount(1, 'data')->assertJsonPath('data.0.category.name', 'Belanja barang');
});

it('cancels a movement once and restores expected_cash', function () {
    $id = $this->postJson($this->url, ($this->body)())->json('data.id');

    $this->postJson("/api/v1/cash-movements/{$id}/cancel", ['reason' => 'Salah ketik'])
        ->assertOk()
        ->assertJsonPath('data.cancel_reason', 'Salah ketik');
    $this->postJson("/api/v1/cash-movements/{$id}/cancel", ['reason' => 'lagi'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CASH_MOVEMENT_ALREADY_CANCELLED');

    expect($this->shift->refresh()->expected_cash)->toBe(500000)
        ->and(AuditLog::query()->where('action', 'cash.cancelled')->count())->toBe(1);
});

it('requires a cancel reason', function () {
    $id = $this->postJson($this->url, ($this->body)())->json('data.id');

    $this->postJson("/api/v1/cash-movements/{$id}/cancel", [])->assertUnprocessable();
});

it('rejects recording and cancelling on a closed shift', function () {
    $id = $this->postJson($this->url, ($this->body)())->json('data.id');
    $this->shift->update(['status' => 'closed', 'closed_at' => now(), 'counted_cash' => 0]);

    $this->postJson($this->url, ($this->body)())->assertUnprocessable()->assertJsonPath('error.code', 'SHIFT_NOT_OPEN');
    $this->postJson("/api/v1/cash-movements/{$id}/cancel", ['reason' => 'x'])
        ->assertUnprocessable()->assertJsonPath('error.code', 'SHIFT_NOT_OPEN');
});

it('rejects recording on a stale shift', function () {
    $this->shift->update(['opened_at' => now()->subDays(2)]);

    $this->postJson($this->url, ($this->body)())->assertUnprocessable()->assertJsonPath('error.code', 'SHIFT_STALE');
});

it('lets only the shift owner record and cancel', function () {
    $id = $this->postJson($this->url, ($this->body)())->json('data.id');

    foreach ([Role::Cashier, Role::Supervisor, Role::Admin] as $role) {
        actingAsRole($role, $this->outlet);
        $this->postJson($this->url, ($this->body)())->assertForbidden();
        $this->postJson("/api/v1/cash-movements/{$id}/cancel", ['reason' => 'x'])->assertForbidden();
    }

    actingAsRole(Role::Supervisor, Outlet::factory()->create());
    $this->getJson($this->url)->assertForbidden();
});

it('protects records in the database', function (string $sql) {
    $this->postJson($this->url, ($this->body)())->assertCreated();

    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class);
})->with(['DELETE FROM cash_movements', 'UPDATE cash_movements SET amount = 1']);
