<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\IndexStockMovementRequest;
use App\Http\Requests\Stock\IndexStockRequest;
use App\Http\Requests\Stock\InitializeStockRequest;
use App\Http\Resources\StockBalanceResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Outlet;
use App\Models\StockBalance;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Services\StockService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class StockController extends Controller
{
    public function __construct(
        private readonly StockService $stock,
        private readonly StockRepositoryInterface $repository,
    ) {}

    public function index(IndexStockRequest $request, Outlet $outlet): JsonResponse
    {
        $filters = $request->toFilters();
        $counts = $this->repository->stockStatusCounts($outlet, $filters);
        $total = $filters->statuses === []
            ? array_sum($counts)
            : array_sum(array_map(fn (StockStatus $status): int => $counts[$status->value], $filters->statuses));
        $paginator = $this->repository->paginateBalances($outlet, $filters, $total);

        $meta = ['status_counts' => $counts];
        if ($request->user()->can('viewCost', [StockBalance::class, $outlet])) {
            $meta['total_stock_value'] = $this->repository->totalStockValue($outlet->id);
        }

        return ApiResponse::success(
            StockBalanceResource::collection($paginator->items()),
            'Daftar stok.',
            $paginator,
            meta: $meta,
        );
    }

    public function movements(IndexStockMovementRequest $request, Outlet $outlet): JsonResponse
    {
        $paginator = $this->repository->paginateMovements($outlet->id, $request->toFilters());

        return ApiResponse::success(
            StockMovementResource::collection($paginator->items()),
            'Riwayat mutasi stok.',
            $paginator,
        );
    }

    public function initialize(InitializeStockRequest $request, Outlet $outlet): JsonResponse
    {
        $balances = $this->stock->initialize($outlet, $request->items());

        return ApiResponse::success(StockBalanceResource::collection($balances), 'Stok awal disimpan.', status: 201);
    }
}
