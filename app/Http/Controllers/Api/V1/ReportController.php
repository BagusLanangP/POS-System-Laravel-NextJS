<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\CartRemovalReportRequest;
use App\Http\Requests\Report\DailyReportRequest;
use App\Services\ReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function dailyOutlet(DailyReportRequest $request): JsonResponse
    {
        return ApiResponse::success($this->reports->dailyOutlet($request->outlet(), $request->reportDate()), 'Laporan harian gerai.');
    }

    public function dailyCashier(DailyReportRequest $request): JsonResponse
    {
        return ApiResponse::success($this->reports->dailyCashier($request->outlet(), $request->reportDate()), 'Laporan harian kasir.');
    }

    public function cartRemovals(CartRemovalReportRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->reports->cartRemovals($request->outlet(), $request->reportDate(), $request->cashierId()),
            'Barang dihapus dari keranjang.',
        );
    }
}
