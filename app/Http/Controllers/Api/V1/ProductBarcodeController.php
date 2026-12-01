<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Barcode\StoreBarcodeRequest;
use App\Http\Requests\Barcode\UpdateBarcodeRequest;
use App\Http\Resources\ProductBarcodeResource;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Services\ProductBarcodeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ProductBarcodeController extends Controller
{
    public function __construct(private readonly ProductBarcodeService $barcodes) {}

    public function store(StoreBarcodeRequest $request, Product $product): JsonResponse
    {
        $barcode = $this->barcodes->add(
            $product,
            $request->string('barcode')->toString(),
            $request->boolean('is_primary'),
        );

        return ApiResponse::success(new ProductBarcodeResource($barcode), 'Barcode ditambahkan.', status: 201);
    }

    public function update(UpdateBarcodeRequest $request, ProductBarcode $barcode): JsonResponse
    {
        $barcode = $this->barcodes->makePrimary($barcode);

        return ApiResponse::success(new ProductBarcodeResource($barcode), 'Barcode utama diperbarui.');
    }

    public function destroy(ProductBarcode $barcode): JsonResponse
    {
        Gate::authorize('delete', $barcode);

        $this->barcodes->delete($barcode);

        return ApiResponse::success(null, 'Barcode dihapus.');
    }
}
