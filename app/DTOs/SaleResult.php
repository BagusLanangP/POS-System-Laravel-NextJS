<?php

namespace App\DTOs;

use App\Models\Sale;

/**
 * Hasil SaleService::create. created=false berarti client_uuid sudah pernah
 * dipakai kasir ini dan sale lama dikembalikan apa adanya.
 */
final readonly class SaleResult
{
    public function __construct(
        public Sale $sale,
        public bool $created,
    ) {}
}
