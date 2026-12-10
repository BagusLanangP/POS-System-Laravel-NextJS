<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Promo;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-10 06:00:00 UTC');

    $this->outlet = Outlet::factory()->create();
    $this->other = Outlet::factory()->create();
    $this->product = Product::factory()->pricedAt($this->outlet, 5000)->pricedAt($this->other, 4000)->create(['name' => 'Teh Botol']);

    $this->payload = fn (array $overrides = []) => [
        'product_id' => $this->product->id,
        'outlet_id' => $this->outlet->id,
        'type' => 'percent',
        'value' => 10,
        'starts_at' => '2026-12-11T00:00:00+08:00',
        'ends_at' => '2026-12-18T00:00:00+08:00',
        ...$overrides,
    ];
});

it('creates a promo, keeps the exact instant, and audits it', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/promos', ($this->payload)())
        ->assertCreated()
        ->assertJsonPath('data.product.name', 'Teh Botol')
        ->assertJsonPath('data.outlet.id', $this->outlet->id)
        ->assertJsonPath('data.status', 'upcoming')
        ->assertJsonPath('data.starts_at', '2026-12-10T16:00:00+00:00');

    expect(Promo::query()->sole()->starts_at->toIso8601String())->toBe('2026-12-10T16:00:00+00:00')
        ->and(AuditLog::query()->where('action', 'promo.created')->count())->toBe(1);
});

it('lets only an admin create an all-outlet promo', function () {
    actingAsRole(Role::StoreHead, $this->outlet);
    $this->postJson('/api/v1/promos', ($this->payload)(['outlet_id' => null]))->assertForbidden();

    actingAsRole(Role::Admin);
    $this->postJson('/api/v1/promos', ($this->payload)(['outlet_id' => null]))
        ->assertCreated()
        ->assertJsonPath('data.outlet', null);
});

it('limits a store head to their own outlet', function () {
    $global = Promo::factory()->create(['product_id' => $this->product->id, 'outlet_id' => null]);
    $foreign = Promo::factory()->create(['product_id' => $this->product->id, 'outlet_id' => $this->other->id]);
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->postJson('/api/v1/promos', ($this->payload)(['outlet_id' => $this->other->id]))->assertForbidden();
    $this->patchJson("/api/v1/promos/{$global->id}", ['is_active' => false])->assertForbidden();
    $this->patchJson("/api/v1/promos/{$foreign->id}", ['is_active' => false])->assertForbidden();
    $this->getJson('/api/v1/promos')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $global->id);
});

it('is closed to cashiers and supervisors', function (Role $role) {
    actingAsRole($role, $this->outlet);

    $this->getJson('/api/v1/promos')->assertForbidden();
    $this->postJson('/api/v1/promos', ($this->payload)())->assertForbidden();
})->with([Role::Cashier, Role::Supervisor]);

it('rejects an invalid period or value', function (array $overrides, string $code) {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/promos', ($this->payload)($overrides))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', $code);
})->with([
    'ends before it starts' => [['ends_at' => '2026-12-10T00:00:00+08:00'], 'PROMO_INVALID_PERIOD'],
    'over 100 percent' => [['value' => 101], 'PROMO_INVALID_VALUE'],
    'nominal above the outlet price' => [['type' => 'nominal', 'value' => 5001], 'PROMO_INVALID_VALUE'],
]);

it('compares an all-outlet nominal promo with the cheapest price', function () {
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/promos', ($this->payload)(['outlet_id' => null, 'type' => 'nominal', 'value' => 4500]))
        ->assertJsonPath('error.code', 'PROMO_INVALID_VALUE');
});

it('rejects overlapping active promos but allows back-to-back ones', function () {
    actingAsRole(Role::Admin);
    $this->postJson('/api/v1/promos', ($this->payload)())->assertCreated();

    $this->postJson('/api/v1/promos', ($this->payload)(['value' => 20]))
        ->assertConflict()
        ->assertJsonPath('error.code', 'PROMO_OVERLAP');

    $this->postJson('/api/v1/promos', ($this->payload)([
        'starts_at' => '2026-12-18T00:00:00+08:00',
        'ends_at' => '2026-12-20T00:00:00+08:00',
    ]))->assertCreated();
});

it('updates and stops a promo', function () {
    actingAsRole(Role::StoreHead, $this->outlet);
    $promo = Promo::factory()->create(['product_id' => $this->product->id, 'outlet_id' => $this->outlet->id, 'value' => 10]);

    $this->patchJson("/api/v1/promos/{$promo->id}", ['value' => 25])->assertOk()->assertJsonPath('data.value', 25);
    $this->patchJson("/api/v1/promos/{$promo->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.status', 'inactive');
    $this->patchJson("/api/v1/promos/{$promo->id}", ['value' => 101])->assertJsonPath('error.code', 'PROMO_INVALID_VALUE');

    expect(AuditLog::query()->where('action', 'promo.updated')->count())->toBe(2);
});

it('filters by status and product name', function () {
    actingAsRole(Role::Admin);
    $running = Promo::factory()->create(['product_id' => $this->product->id, 'outlet_id' => $this->outlet->id]);
    Promo::factory()->create([
        'product_id' => Product::factory()->create(['name' => 'Gula'])->id,
        'starts_at' => now()->subDays(5),
        'ends_at' => now()->subDay(),
    ]);

    $this->getJson('/api/v1/promos?status=running')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $running->id);
    $this->getJson('/api/v1/promos?status=ended')->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.name', 'Gula');
    $this->getJson('/api/v1/promos?search=teh')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $running->id);
});
