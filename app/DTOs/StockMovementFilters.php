<?php

namespace App\DTOs;

use App\Enums\StockMovementType;
use Carbon\CarbonImmutable;

final readonly class StockMovementFilters
{
    /**
     * @param  CarbonImmutable|null  $from  Awal hari tanggal lokal gerai (inklusif).
     * @param  CarbonImmutable|null  $to  Akhir hari tanggal lokal gerai (inklusif).
     */
    public function __construct(
        public ?int $productId = null,
        public ?StockMovementType $type = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public int $perPage = 15,
    ) {}
}
