<?php

namespace App\Repositories\Eloquent;

use App\DTOs\AuditLogFilters;
use App\Models\AuditLog;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Support\AuditActions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

class AuditLogRepository implements AuditLogRepositoryInterface
{
    public function paginate(AuditLogFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function count(AuditLogFilters $filters): int
    {
        return $this->filtered($filters)->count();
    }

    public function cursor(AuditLogFilters $filters): LazyCollection
    {
        return $this->filtered($filters)->with('user')->orderBy('created_at')->orderBy('id')->lazy(500);
    }

    /**
     * @return Builder<AuditLog>
     */
    private function filtered(AuditLogFilters $f): Builder
    {
        $query = AuditLog::query()->where('created_at', '>=', $f->from);

        if ($f->to !== null) {
            $query->where('created_at', '<=', $f->to);
        }

        if ($f->userId !== null) {
            $query->where('user_id', $f->userId);
        }

        if ($f->actions !== []) {
            $query->whereIn('action', $f->actions);
        }

        if ($f->group !== null) {
            $codes = array_keys(array_filter(
                AuditActions::catalog(),
                fn (array $a): bool => $a['group'] === $f->group,
            ));
            $query->whereIn('action', $codes);
        }

        if ($f->subjectType !== null) {
            $query->where('subject_type', $f->subjectType);
        }

        if ($f->subjectId !== null) {
            $query->where('subject_id', $f->subjectId);
        }

        if ($f->search !== null) {
            $like = '%'.addcslashes($f->search, '%_\\').'%';

            $query->where(fn (Builder $q) => $q
                ->where('action', 'ilike', $like)
                ->orWhereRaw('payload::text ilike ?', [$like])
                ->orWhereHas('user', fn (Builder $u) => $u
                    ->where('name', 'ilike', $like)
                    ->orWhere('username', 'ilike', $like)));
        }

        return $query;
    }
}
