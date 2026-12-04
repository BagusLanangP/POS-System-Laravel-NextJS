<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\IndexStockDocumentRequest;
use App\Http\Requests\Stock\StoreStockOpnameRequest;
use App\Http\Resources\StockOpnameResource;
use App\Models\Outlet;
use App\Models\StockOpname;
use App\Services\StockOpnameService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class StockOpnameController extends Controller
{
    public function __construct(private readonly StockOpnameService $opnames) {}

    public function index(IndexStockDocumentRequest $request, Outlet $outlet): JsonResponse
    {
        $paginator = $this->opnames->paginate($outlet, $request->perPage());

        return ApiResponse::success(StockOpnameResource::collection($paginator->items()), 'Daftar stock opname.', paginator: $paginator);
    }

    public function store(StoreStockOpnameRequest $request, Outlet $outlet): JsonResponse
    {
        $opname = $this->opnames->create($outlet, $request->reason(), $request->counted());

        return ApiResponse::success(new StockOpnameResource($opname), 'Stock opname disimpan.', status: 201);
    }

    public function show(IndexStockDocumentRequest $request, Outlet $outlet, StockOpname $opname): JsonResponse
    {
        abort_if($opname->outlet_id !== $outlet->id, 404);

        return ApiResponse::success(new StockOpnameResource($this->opnames->loadDetail($opname)), 'Detail stock opname.');
    }
}
