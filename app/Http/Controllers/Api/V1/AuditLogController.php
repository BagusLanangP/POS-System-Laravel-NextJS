<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\IndexAuditLogRequest;
use App\Http\Requests\Audit\PurgeAuditLogRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Services\AuditPurgeService;
use App\Support\ApiResponse;
use App\Support\AuditActions;
use App\Support\AuditCsvWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogService $logs,
        private readonly AuditPurgeService $purger,
    ) {}

    public function index(IndexAuditLogRequest $request): JsonResponse
    {
        $paginator = $this->logs->paginate($request->toFilters(), $this->perPage($request));

        return ApiResponse::success(AuditLogResource::collection($paginator->items()), paginator: $paginator);
    }

    public function actions(): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $data = [];
        foreach (AuditActions::catalog() as $code => $meta) {
            $data[] = ['code' => $code, 'label' => $meta['label'], 'group' => $meta['group']];
        }

        return ApiResponse::success($data);
    }

    public function export(IndexAuditLogRequest $request): StreamedResponse
    {
        Gate::authorize('export', AuditLog::class);

        $export = $this->logs->export($request->toFilters(), $request->user());
        $name = 'log-aktivitas-'.now(config('audit.timezone'))->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($export): void {
            $out = fopen('php://output', 'w');
            AuditCsvWriter::writeHeader($out);

            foreach ($export['rows'] as $log) {
                AuditCsvWriter::writeRow($out, $log);
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function purgeable(PurgeAuditLogRequest $request): JsonResponse
    {
        return ApiResponse::success([
            ...$this->purger->preview($request->before()),
            'min_days' => $this->purger->minDays(),
            'latest_allowed_before' => $request->latestAllowedBefore()->toDateString(),
        ]);
    }

    public function purge(PurgeAuditLogRequest $request): JsonResponse
    {
        $result = $this->purger->purge($request->user(), $request->before(), $request->string('pin')->toString());

        return ApiResponse::success($result, 'Log dibersihkan.');
    }
}
