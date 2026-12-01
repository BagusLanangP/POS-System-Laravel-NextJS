<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\LookupProductRequest;
use App\Http\Resources\LookupResource;
use App\Services\ProductLookupService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ProductLookupController extends Controller
{
    public function __construct(private readonly ProductLookupService $lookup) {}

    public function __invoke(LookupProductRequest $request): JsonResponse
    {
        $outletId = $request->outletId();

        $sellable = $request->filled('barcode')
            ? $this->lookup->byBarcode($request->string('barcode')->toString(), $outletId)
            : $this->lookup->byProductId($request->integer('product_id'), $outletId);

        return ApiResponse::success(new LookupResource($sellable));
    }
}
