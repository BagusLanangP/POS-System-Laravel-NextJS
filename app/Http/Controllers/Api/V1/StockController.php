<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\InitializeStockRequest;
use App\Http\Resources\StockBalanceResource;
use App\Models\Outlet;
use App\Services\StockService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class StockController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    public function initialize(InitializeStockRequest $request, Outlet $outlet): JsonResponse
    {
        $balances = $this->stock->initialize($outlet, $request->items());

        return ApiResponse::success(StockBalanceResource::collection($balances), 'Stok awal disimpan.', status: 201);
    }
}
