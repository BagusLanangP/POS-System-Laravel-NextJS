<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;

it('lists all categories flat with counts for any role', function () {
    $drinks = Category::factory()->create(['name' => 'Minuman']);
    $soft = Category::factory()->childOf($drinks)->create(['name' => 'Minuman Ringan']);
    Product::factory()->count(2)->create(['category_id' => $soft->id]);
    actingAsRole(Role::Cashier);

    $response = $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(2, 'data');

    $byName = collect($response->json('data'))->keyBy('name');
    expect($byName['Minuman'])->toMatchArray(['parent_id' => null, 'children_count' => 1, 'products_count' => 0])
        ->and($byName['Minuman Ringan'])->toMatchArray(['parent_id' => $drinks->id, 'children_count' => 0, 'products_count' => 2]);
});

it('lets an admin create a top-level category and a sub-category', function () {
    actingAsRole(Role::Admin);

    $parentId = $this->postJson('/api/v1/categories', ['name' => 'Minuman'])
        ->assertCreated()
        ->assertJsonPath('data.parent_id', null)
        ->json('data.id');

    $this->postJson('/api/v1/categories', ['name' => 'Air Mineral', 'parent_id' => $parentId])
        ->assertCreated()
        ->assertJsonPath('data.parent_id', $parentId);
});

it('rejects a duplicate name under the same parent, including top level', function () {
    $parent = Category::factory()->create(['name' => 'Minuman']);
    Category::factory()->childOf($parent)->create(['name' => 'Kopi']);
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/categories', ['name' => 'Minuman'])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['name']]]);

    $this->postJson('/api/v1/categories', ['name' => 'Kopi', 'parent_id' => $parent->id])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['errors' => ['name']]]);
});

it('allows the same name under different parents', function () {
    $a = Category::factory()->create();
    $b = Category::factory()->create();
    Category::factory()->childOf($a)->create(['name' => 'Lainnya']);
    actingAsRole(Role::Admin);

    $this->postJson('/api/v1/categories', ['name' => 'Lainnya', 'parent_id' => $b->id])
        ->assertCreated();
});

it('lets an admin rename and move a category', function () {
    $category = Category::factory()->create(['name' => 'Lama']);
    $newParent = Category::factory()->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Baru', 'parent_id' => $newParent->id])
        ->assertOk()
        ->assertJsonPath('data.name', 'Baru')
        ->assertJsonPath('data.parent_id', $newParent->id);
});

it('lets a sub-category be moved back to the top level', function () {
    $category = Category::factory()->childOf(Category::factory()->create())->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/categories/{$category->id}", ['parent_id' => null])
        ->assertOk()
        ->assertJsonPath('data.parent_id', null);
});

it('rejects a category becoming its own parent', function () {
    $category = Category::factory()->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/categories/{$category->id}", ['parent_id' => $category->id])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CATEGORY_CYCLE');
});

it('rejects a parent that would create a cycle', function () {
    $a = Category::factory()->create();
    $b = Category::factory()->childOf($a)->create();
    $c = Category::factory()->childOf($b)->create();
    actingAsRole(Role::Admin);

    $this->patchJson("/api/v1/categories/{$a->id}", ['parent_id' => $c->id])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CATEGORY_CYCLE');

    expect($a->fresh()->parent_id)->toBeNull();
});

it('deletes an empty category', function () {
    $category = Category::factory()->create();
    actingAsRole(Role::Admin);

    $this->deleteJson("/api/v1/categories/{$category->id}")->assertOk();

    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
});

it('refuses to delete a category that still has sub-categories or products', function (string $content) {
    $category = Category::factory()->create();
    $content === 'child'
        ? Category::factory()->childOf($category)->create()
        : Product::factory()->create(['category_id' => $category->id]);
    actingAsRole(Role::Admin);

    $this->deleteJson("/api/v1/categories/{$category->id}")
        ->assertConflict()
        ->assertJsonPath('error.code', 'CATEGORY_IN_USE');

    $this->assertDatabaseHas('categories', ['id' => $category->id]);
})->with(['child', 'product']);

it('forbids non-admins from changing categories', function (Role $role) {
    $category = Category::factory()->create();
    actingAsRole($role);

    $this->postJson('/api/v1/categories', ['name' => 'X'])->assertForbidden();
    $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'X'])->assertForbidden();
    $this->deleteJson("/api/v1/categories/{$category->id}")->assertForbidden();
    $this->getJson("/api/v1/categories/{$category->id}")->assertOk();
})->with([Role::StoreHead, Role::Supervisor, Role::Cashier]);
