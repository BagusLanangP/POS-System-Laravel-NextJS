<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OutletPrice\IndexOutletPriceRequest;
use App\Http\Requests\OutletPrice\UpsertOutletPriceRequest;
use App\Http\Resources\OutletPriceResource;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Services\OutletPriceService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class OutletPriceController extends Controller
{
    public function __construct(private readonly OutletPriceService $prices) {}

    public function index(IndexOutletPriceRequest $request, Outlet $outlet): JsonResponse
    {
        $paginator = $this->prices->paginate($outlet, $request->toFilters());

        return ApiResponse::success(OutletPriceResource::collection($paginator->items()), paginator: $paginator);
    }

    public function upsert(UpsertOutletPriceRequest $request, Outlet $outlet): JsonResponse
    {
        $result = $this->prices->upsert($outlet, $request->prices());

        return ApiResponse::success([
            'summary' => [
                'created' => $result->created,
                'updated' => $result->updated,
                'unchanged' => $result->unchanged,
            ],
            'prices' => OutletPriceResource::collection($result->prices),
        ], 'Harga disimpan.');
    }

    public function destroy(Outlet $outlet, Product $product): JsonResponse
    {
        Gate::authorize('manage', [OutletPrice::class, $outlet]);

        $this->prices->delete($outlet, $product);

        return ApiResponse::success(null, 'Harga dihapus.');
    }
}
