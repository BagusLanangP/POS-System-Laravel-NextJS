<?php

namespace App\DTOs;

use Carbon\CarbonImmutable;

final readonly class AuditLogFilters
{
    /**
     * @param  list<string>  $actions  kode aksi persis; kosong = semua
     */
    public function __construct(
        public CarbonImmutable $from,
        public ?CarbonImmutable $to = null,
        public ?int $userId = null,
        public array $actions = [],
        public ?string $group = null,
        public ?string $subjectType = null,
        public ?int $subjectId = null,
        public ?string $search = null,
    ) {}

    /**
     * Filter yang dicatat di audit.exported (hanya yang terisi).
     *
     * @return array<string, mixed>
     */
    public function toAudit(): array
    {
        return array_filter([
            'from' => $this->from->toIso8601String(),
            'to' => $this->to?->toIso8601String(),
            'user_id' => $this->userId,
            'action' => $this->actions === [] ? null : $this->actions,
            'group' => $this->group,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
            'q' => $this->search,
        ], fn (mixed $v): bool => $v !== null);
    }
}
