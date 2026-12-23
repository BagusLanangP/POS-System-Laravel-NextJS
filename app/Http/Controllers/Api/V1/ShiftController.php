<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shift\CloseShiftRequest;
use App\Http\Requests\Shift\IndexShiftRequest;
use App\Http\Requests\Shift\OpenShiftRequest;
use App\Http\Resources\ShiftResource;
use App\Models\Shift;
use App\Services\ShiftService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function index(IndexShiftRequest $request): JsonResponse
    {
        $paginator = $this->shifts->paginate($request->user(), $request->status(), $request->perPage());

        return ApiResponse::success(ShiftResource::collection($paginator->items()), 'Daftar shift.', paginator: $paginator);
    }

    public function summary(Shift $shift): JsonResponse
    {
        Gate::authorize('view', $shift);

        $summary = $this->shifts->summary($shift);

        // Hitung buta: dari angka-angka ini kas seharusnya bisa dihitung.
        if (Gate::denies('viewExpectedCash', $shift)) {
            unset($summary['cash_in'], $summary['change_out'], $summary['totals_by_method']);
        }

        return ApiResponse::success([
            ...$summary,
            'shift' => new ShiftResource($summary['shift']),
        ], 'Ringkasan shift.');
    }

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
