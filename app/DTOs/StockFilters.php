<?php

namespace App\DTOs;

use App\Enums\StockSort;
use App\Enums\StockStatus;

final readonly class StockFilters
{
    /**
     * @param  list<StockStatus>  $statuses  kosong = semua status
     */
    public function __construct(
        public ?string $search = null,
        public ?int $categoryId = null,
        public array $statuses = [],
        public StockSort $sort = StockSort::Name,
        public bool $includeInactive = false,
        public int $perPage = 15,
    ) {}
}
