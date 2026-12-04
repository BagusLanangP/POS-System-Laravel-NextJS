<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\IndexStockDocumentRequest;
use App\Http\Requests\Stock\StoreStockReceiptRequest;
use App\Http\Resources\StockReceiptResource;
use App\Models\Outlet;
use App\Models\StockReceipt;
use App\Services\StockReceiptService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class StockReceiptController extends Controller
{
    public function __construct(private readonly StockReceiptService $receipts) {}

    public function index(IndexStockDocumentRequest $request, Outlet $outlet): JsonResponse
    {
        $paginator = $this->receipts->paginate($outlet, $request->perPage());

        return ApiResponse::success(StockReceiptResource::collection($paginator->items()), 'Daftar penerimaan barang.', paginator: $paginator);
    }

    public function store(StoreStockReceiptRequest $request, Outlet $outlet): JsonResponse
    {
        $receipt = $this->receipts->create($outlet, $request->receiptHeader(), $request->items());

        return ApiResponse::success(new StockReceiptResource($receipt), 'Penerimaan barang disimpan.', status: 201);
    }

    public function show(IndexStockDocumentRequest $request, Outlet $outlet, StockReceipt $receipt): JsonResponse
    {
        abort_if($receipt->outlet_id !== $outlet->id, 404);

        return ApiResponse::success(new StockReceiptResource($this->receipts->loadDetail($receipt)), 'Detail penerimaan barang.');
    }
}
