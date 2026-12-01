<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\IndexProductRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Tidak ada endpoint DELETE: produk dinonaktifkan lewat is_active, karena
 * penjualan, stok, dan promo merujuk ke produk.
 */
class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    public function index(IndexProductRequest $request): JsonResponse
    {
        $paginator = $this->products->paginate($request->toFilters());

        return ApiResponse::success(ProductResource::collection($paginator->items()), paginator: $paginator);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->products->create($request->toData());

        return ApiResponse::success(new ProductResource($product), 'Produk dibuat.', status: 201);
    }

    public function show(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        return ApiResponse::success(new ProductResource($product->load(['category', 'barcodes'])));
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $product = $this->products->update($product, $request->validated());

        return ApiResponse::success(new ProductResource($product), 'Produk diperbarui.');
    }
}
