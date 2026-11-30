<?php

use App\Enums\Role;
use App\Models\Outlet;
use Illuminate\Support\Facades\Route;

/*
 * EnsureOutletAccess dipasang di semua route yang butuh login.
 * Di sini dipasang ke route uji supaya perilakunya bisa dites terpisah
 * dari endpoint mana pun.
 */
beforeEach(function () {
    Route::middleware(['api', 'auth:sanctum', 'outlet.access'])
        ->prefix('api/_test')
        ->group(function () {
            Route::get('/outlets/{outlet}', fn (Outlet $outlet) => ['id' => $outlet->id]);
            Route::get('/report', fn () => ['ok' => true]);
            Route::post('/report', fn () => ['ok' => true]);
        });
});

it('lets a non-admin access their own outlet via the route parameter', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Cashier, $outlet);

    $this->getJson("/api/_test/outlets/{$outlet->id}")->assertOk();
});

it('blocks a non-admin from another outlet via the route parameter', function () {
    $other = Outlet::factory()->create();
    actingAsRole(Role::Cashier);

    $this->getJson("/api/_test/outlets/{$other->id}")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('blocks a non-admin from another outlet via the query string', function () {
    $other = Outlet::factory()->create();
    actingAsRole(Role::Supervisor);

    $this->getJson("/api/_test/report?outlet_id={$other->id}")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('blocks a non-admin from another outlet via the request body', function () {
    $other = Outlet::factory()->create();
    actingAsRole(Role::StoreHead);

    $this->postJson('/api/_test/report', ['outlet_id' => $other->id])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('blocks a query string outlet even when the body names the user outlet', function () {
    $own = Outlet::factory()->create();
    $other = Outlet::factory()->create();
    actingAsRole(Role::Cashier, $own);

    $this->postJson("/api/_test/report?outlet_id={$other->id}", ['outlet_id' => $own->id])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'OUTLET_ACCESS_DENIED');
});

it('blocks a non-numeric outlet id', function () {
    actingAsRole(Role::Cashier);

    $this->getJson('/api/_test/report?outlet_id[]=1')
        ->assertForbidden();
});

it('allows a non-admin request that targets their own outlet or no outlet', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Cashier, $outlet);

    $this->getJson("/api/_test/report?outlet_id={$outlet->id}")->assertOk();
    $this->getJson('/api/_test/report')->assertOk();
});

it('lets an admin access any outlet', function () {
    $outlet = Outlet::factory()->create();
    actingAsRole(Role::Admin);

    $this->getJson("/api/_test/outlets/{$outlet->id}")->assertOk();
    $this->getJson("/api/_test/report?outlet_id={$outlet->id}")->assertOk();
});
