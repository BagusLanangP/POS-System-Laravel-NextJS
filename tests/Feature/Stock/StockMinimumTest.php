<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->outlet = Outlet::factory()->create();
    $this->product = Product::factory()->create();
    $this->url = "/api/v1/outlets/{$this->outlet->id}/stock/minimums/{$this->product->id}";
});

it('sets, changes and removes a product minimum with audit', function () {
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->putJson($this->url, ['min_qty' => 10])->assertOk()->assertJsonPath('data.min_qty', 10);
    $this->putJson($this->url, ['min_qty' => 10])->assertOk();
    $this->putJson($this->url, ['min_qty' => 6])->assertOk();
    expect(DB::table('stock_minimums')->pluck('min_qty')->all())->toBe([6]);

    $this->deleteJson($this->url)->assertOk();
    $this->deleteJson($this->url)->assertOk();
    expect(DB::table('stock_minimums')->count())->toBe(0);

    // Nilai yang sama dan penghapusan kedua tidak dicatat.
    $logs = AuditLog::query()->where('action', 'stock.minimum_changed')->orderBy('id')->get();
    expect($logs->map(fn (AuditLog $log): array => [$log->payload['old_min_qty'], $log->payload['new_min_qty']])->all())
        ->toBe([[null, 10], [10, 6], [6, null]]);
});

it('rejects invalid minimums', function (mixed $value) {
    actingAsRole(Role::Admin);

    $this->putJson($this->url, ['min_qty' => $value])->assertUnprocessable();
})->with([0, -1, 1.5, null, 1_000_001]);

it('forbids cashiers, supervisors and store heads of another outlet', function (Role $role, bool $sameOutlet) {
    actingAsRole($role, $sameOutlet ? $this->outlet : null);

    $this->putJson($this->url, ['min_qty' => 5])->assertForbidden();
    $this->deleteJson($this->url)->assertForbidden();
})->with([[Role::Cashier, true], [Role::Supervisor, true], [Role::StoreHead, false]]);

it('stores the category minimum and keeps it when not sent', function () {
    actingAsRole(Role::Admin);

    $id = $this->postJson('/api/v1/categories', ['name' => 'Minuman', 'stock_minimum' => 12])
        ->assertCreated()->assertJsonPath('data.stock_minimum', 12)->json('data.id');
    $this->patchJson("/api/v1/categories/{$id}", ['name' => 'Minuman dingin'])
        ->assertOk()->assertJsonPath('data.stock_minimum', 12);
    $this->patchJson("/api/v1/categories/{$id}", ['stock_minimum' => null])
        ->assertOk()->assertJsonPath('data.stock_minimum', null);
    $this->patchJson("/api/v1/categories/{$id}", ['stock_minimum' => 0])->assertUnprocessable();

    expect(Category::findOrFail($id)->stock_minimum)->toBeNull()
        ->and(AuditLog::query()->where('action', 'category.updated')->count())->toBe(2);
});
