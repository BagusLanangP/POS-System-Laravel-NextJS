<?php

namespace App\DTOs;

use App\Enums\StockMovementType;

/**
 * Satu baris mutasi stok untuk StockService::apply().
 * unitCost wajib untuk initial/receive/void; selain itu diambil dari avg_cost saldo.
 */
final readonly class StockLine
{
    public function __construct(
        public int $productId,
        public StockMovementType $type,
        public int $qtyChange,
        public ?int $unitCost = null,
    ) {}
}
