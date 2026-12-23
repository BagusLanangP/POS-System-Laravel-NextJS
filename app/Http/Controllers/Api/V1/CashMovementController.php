<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\CancelCashMovementRequest;
use App\Http\Requests\Cash\StoreCashMovementRequest;
use App\Http\Resources\CashMovementResource;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Services\CashMovementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CashMovementController extends Controller
{
    public function __construct(private readonly CashMovementService $movements) {}

    public function index(Shift $shift): JsonResponse
    {
        Gate::authorize('view', $shift);

        return ApiResponse::success(CashMovementResource::collection($this->movements->listForShift($shift)), 'Catatan kas shift.');
    }

    public function store(StoreCashMovementRequest $request, Shift $shift): JsonResponse
    {
        $movement = $this->movements->record(
            $shift,
            $request->validated('client_uuid'),
            $request->category(),
            (int) $request->validated('amount'),
            $request->validated('note'),
        );

        return ApiResponse::success(
            new CashMovementResource($movement),
            'Kas dicatat.',
            status: $movement->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function cancel(CancelCashMovementRequest $request, CashMovement $cashMovement): JsonResponse
    {
        $movement = $this->movements->cancel($cashMovement, $request->validated('reason'));

        return ApiResponse::success(new CashMovementResource($movement), 'Catatan kas dibatalkan.');
    }
}
