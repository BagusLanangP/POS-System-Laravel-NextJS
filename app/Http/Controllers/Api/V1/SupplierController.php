<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Services\SupplierService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SupplierController extends Controller
{
    public function __construct(private readonly SupplierService $suppliers) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Supplier::class);

        return ApiResponse::success(SupplierResource::collection($this->suppliers->all()), 'Daftar supplier.');
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $supplier = $this->suppliers->create($request->validated());

        return ApiResponse::success(new SupplierResource($supplier), 'Supplier dibuat.', status: 201);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier = $this->suppliers->update($supplier, $request->validated());

        return ApiResponse::success(new SupplierResource($supplier), 'Supplier diperbarui.');
    }
}
