<?php

namespace App\DTOs;

use App\Enums\Unit;

final readonly class CreateProductData
{
    /**
     * @param  list<array{barcode: string, is_primary: bool}>  $barcodes
     */
    public function __construct(
        public string $sku,
        public string $name,
        public int $categoryId,
        public Unit $unit,
        public array $barcodes = [],
    ) {}
}
