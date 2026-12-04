<?php

namespace App\DTOs;

final readonly class StockFilters
{
    public function __construct(
        public ?string $search = null,
        public ?int $categoryId = null,
        public bool $negativeOnly = false,
        public bool $includeInactive = false,
        public int $perPage = 15,
    ) {}
}
