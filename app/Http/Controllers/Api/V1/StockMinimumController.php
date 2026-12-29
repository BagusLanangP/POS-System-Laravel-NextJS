<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\UpdateStockMinimumRequest;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Services\StockMinimumService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StockMinimumController extends Controller
{
    public function __construct(private readonly StockMinimumService $minimums) {}

    public function update(UpdateStockMinimumRequest $request, Outlet $outlet, Product $product): JsonResponse
    {
        $minQty = $request->integer('min_qty');
        $this->minimums->set($outlet, $product, $minQty);

        return ApiResponse::success(['product_id' => $product->id, 'min_qty' => $minQty], 'Batas stok disimpan.');
    }

    public function destroy(Outlet $outlet, Product $product): JsonResponse
    {
        Gate::authorize('manage', [StockBalance::class, $outlet]);

        $this->minimums->set($outlet, $product, null);

        return ApiResponse::success(null, 'Batas stok dihapus.');
    }
}
