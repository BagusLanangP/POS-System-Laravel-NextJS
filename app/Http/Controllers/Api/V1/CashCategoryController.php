<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CashDirection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\StoreCashCategoryRequest;
use App\Http\Requests\Cash\UpdateCashCategoryRequest;
use App\Http\Resources\CashCategoryResource;
use App\Models\CashCategory;
use App\Services\CashCategoryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CashCategoryController extends Controller
{
    public function __construct(private readonly CashCategoryService $categories) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', CashCategory::class);

        return ApiResponse::success(CashCategoryResource::collection($this->categories->all()), 'Kategori kas.');
    }

    public function store(StoreCashCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create(
            $request->validated('name'),
            CashDirection::from($request->validated('direction')),
        );

        return ApiResponse::success(new CashCategoryResource($category), 'Kategori kas dibuat.', status: 201);
    }

    public function update(UpdateCashCategoryRequest $request, CashCategory $cashCategory): JsonResponse
    {
        $category = $this->categories->update($cashCategory, $request->validated());

        return ApiResponse::success(new CashCategoryResource($category), 'Kategori kas diperbarui.');
    }
}
