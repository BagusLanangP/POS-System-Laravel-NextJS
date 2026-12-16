<?php

namespace App\Services;

use App\DTOs\AuditLogFilters;
use App\Exceptions\AuditExportTooLargeException;
use App\Models\AuditLog;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

/**
 * Membaca dan mengunduh log aktivitas (admin dan owner). Mengubah atau
 * menghapus per baris tidak ada; pembersihan ada di AuditPurgeService.
 */
class AuditLogService
{
    public function __construct(
        private readonly AuditLogRepositoryInterface $logs,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function paginate(AuditLogFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $this->logs->paginate($filters, $perPage);
    }

    /**
     * Siapkan unduhan: tolak bila terlalu besar, catat audit.exported, lalu
     * kembalikan baris untuk di-stream.
     *
     * @return array{count: int, rows: LazyCollection<int, AuditLog>}
     */
    public function export(AuditLogFilters $filters, User $actor): array
    {
        $count = $this->logs->count($filters);

        if ($count > (int) config('audit.export_max_rows')) {
            throw new AuditExportTooLargeException;
        }

        $this->audit->record('audit.exported', null, [
            'filters' => $filters->toAudit(),
            'row_count' => $count,
        ], $actor);

        return ['count' => $count, 'rows' => $this->logs->cursor($filters)];
    }
}
