<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shift\CloseShiftRequest;
use App\Http\Requests\Shift\OpenShiftRequest;
use App\Http\Resources\ShiftResource;
use App\Models\Shift;
use App\Services\ShiftService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function current(Request $request): JsonResponse
    {
        $shift = $this->shifts->current($request->user());

        return ApiResponse::success($shift ? new ShiftResource($shift) : null, 'Shift aktif.');
    }

    public function store(OpenShiftRequest $request): JsonResponse
    {
        $shift = $this->shifts->open($request->user(), $request->openingCash());

        return ApiResponse::success(new ShiftResource($shift), 'Shift dibuka.', status: 201);
    }

    public function close(CloseShiftRequest $request, Shift $shift): JsonResponse
    {
        $closed = $this->shifts->close($request->user(), $shift, $request->countedCash(), $request->closingNote());

        return ApiResponse::success(new ShiftResource($closed), 'Shift ditutup.');
    }
}
