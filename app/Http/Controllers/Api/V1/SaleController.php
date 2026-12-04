<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\IndexSaleRequest;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Requests\Sale\VoidSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\SaleService;
use App\Services\VoidService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SaleController extends Controller
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly VoidService $voids,
    ) {}

    public function index(IndexSaleRequest $request): JsonResponse
    {
        $paginator = $this->sales->paginate($request->user(), $request->shiftId(), $request->perPage());

        return ApiResponse::success(SaleResource::collection($paginator->items()), 'Daftar transaksi.', paginator: $paginator);
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        $result = $this->sales->create($request->user(), $request->clientUuid(), $request->items(), $request->payments());

        return $result->created
            ? ApiResponse::success(new SaleResource($result->sale), 'Transaksi disimpan.', status: 201)
            : ApiResponse::success(new SaleResource($result->sale), 'Transaksi sudah tersimpan.');
    }

    public function show(Sale $sale): JsonResponse
    {
        Gate::authorize('view', $sale);

        return ApiResponse::success(new SaleResource($this->sales->loadDetail($sale)), 'Detail transaksi.');
    }

    public function void(VoidSaleRequest $request, Sale $sale): JsonResponse
    {
        $voided = $this->voids->void(
            $request->user(),
            $sale,
            $request->reason(),
            $request->supervisorUsername(),
            $request->supervisorPin(),
        );

        return ApiResponse::success(new SaleResource($voided), 'Transaksi dibatalkan.');
    }
}
