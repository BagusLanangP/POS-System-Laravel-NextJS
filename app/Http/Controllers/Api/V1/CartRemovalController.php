<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CartRemoval\StoreCartRemovalsRequest;
use App\Services\CartRemovalService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CartRemovalController extends Controller
{
    public function __construct(private readonly CartRemovalService $removals) {}

    public function store(StoreCartRemovalsRequest $request): JsonResponse
    {
        $recorded = $this->removals->record($request->user(), $request->shift(), $request->events());

        return ApiResponse::success(['recorded' => $recorded], 'Catatan tersimpan.');
    }
}
