<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Promo\IndexPromoRequest;
use App\Http\Requests\Promo\StorePromoRequest;
use App\Http\Requests\Promo\UpdatePromoRequest;
use App\Http\Resources\PromoResource;
use App\Models\Promo;
use App\Services\PromoService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class PromoController extends Controller
{
    public function __construct(private readonly PromoService $promos) {}

    public function index(IndexPromoRequest $request): JsonResponse
    {
        $paginator = $this->promos->paginate(
            $request->user(),
            $request->filled('outlet_id') ? $request->integer('outlet_id') : null,
            $request->filled('search') ? $request->string('search')->toString() : null,
            $request->filled('status') ? $request->string('status')->toString() : null,
            $request->integer('per_page', 20),
        );

        return ApiResponse::success(PromoResource::collection($paginator->items()), paginator: $paginator);
    }

    public function store(StorePromoRequest $request): JsonResponse
    {
        $promo = $this->promos->create($request->promo());

        return ApiResponse::success(new PromoResource($promo), 'Promo dibuat.', status: 201);
    }

    public function update(UpdatePromoRequest $request, Promo $promo): JsonResponse
    {
        $promo = $this->promos->update($promo, $request->changes());

        return ApiResponse::success(new PromoResource($promo), 'Promo diperbarui.');
    }
}
