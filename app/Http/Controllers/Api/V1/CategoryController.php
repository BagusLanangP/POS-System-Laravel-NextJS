<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CategoryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    /**
     * Daftar datar tanpa paginasi. Frontend menyusunnya menjadi pohon lewat parent_id.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);

        return ApiResponse::success(CategoryResource::collection($this->categories->all()));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create(
            $request->string('name')->toString(),
            $request->filled('parent_id') ? $request->integer('parent_id') : null,
            $request->filled('stock_minimum') ? $request->integer('stock_minimum') : null,
        );

        return ApiResponse::success(new CategoryResource($category), 'Kategori dibuat.', status: 201);
    }

    public function show(Category $category): JsonResponse
    {
        Gate::authorize('view', $category);

        return ApiResponse::success(new CategoryResource($category->loadCount(['children', 'products'])));
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $validated = $request->validated();
        if (array_key_exists('parent_id', $validated) && $validated['parent_id'] !== null) {
            $validated['parent_id'] = (int) $validated['parent_id'];
        }

        if (isset($validated['stock_minimum'])) {
            $validated['stock_minimum'] = (int) $validated['stock_minimum'];
        }

        $category = $this->categories->update($category, $validated);

        return ApiResponse::success(new CategoryResource($category), 'Kategori diperbarui.');
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('delete', $category);

        $this->categories->delete($category);

        return ApiResponse::success(null, 'Kategori dihapus.');
    }
}
