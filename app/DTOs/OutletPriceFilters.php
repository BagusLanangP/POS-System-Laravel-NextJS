<?php

namespace App\DTOs;

final readonly class OutletPriceFilters
{
    public function __construct(
        public ?string $search = null,
        public bool $missingOnly = false,
        public int $perPage = 15,
    ) {}
}
