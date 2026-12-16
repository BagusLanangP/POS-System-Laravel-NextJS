<?php

namespace App\Repositories\Contracts;

use App\DTOs\AuditLogFilters;
use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

/**
 * Hanya membaca: audit_logs append-only, penulisan lewat AuditService.
 */
interface AuditLogRepositoryInterface
{
    /**
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function paginate(AuditLogFilters $filters, int $perPage): LengthAwarePaginator;

    public function count(AuditLogFilters $filters): int;

    /**
     * Terlama dulu, hemat memori (untuk CSV).
     *
     * @return LazyCollection<int, AuditLog>
     */
    public function cursor(AuditLogFilters $filters): LazyCollection;
}
