<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Outlet\StoreOutletRequest;
use App\Http\Requests\Outlet\UpdateOutletRequest;
use App\Http\Resources\OutletResource;
use App\Models\Outlet;
use App\Services\OutletService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Tidak ada endpoint DELETE: gerai dinonaktifkan lewat is_active,
 * karena riwayat transaksi tetap merujuk ke gerai tersebut.
 */
class OutletController extends Controller
{
    public function __construct(private readonly OutletService $outlets) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Outlet::class);

        $paginator = $this->outlets->paginateFor($request->user(), $this->perPage($request));

        return ApiResponse::success(OutletResource::collection($paginator->items()), paginator: $paginator);
    }

    public function store(StoreOutletRequest $request): JsonResponse
    {
        $outlet = $this->outlets->create($request->toData());

        return ApiResponse::success(new OutletResource($outlet), 'Gerai dibuat.', status: 201);
    }

    public function show(Outlet $outlet): JsonResponse
    {
        Gate::authorize('view', $outlet);

        return ApiResponse::success(new OutletResource($outlet));
    }

    public function update(UpdateOutletRequest $request, Outlet $outlet): JsonResponse
    {
        $outlet = $this->outlets->update($outlet, $request->validated());

        return ApiResponse::success(new OutletResource($outlet), 'Gerai diperbarui.');
    }
}
