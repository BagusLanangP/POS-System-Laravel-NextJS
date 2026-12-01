<?php

namespace App\DTOs;

final readonly class ProductFilters
{
    /**
     * @param  int|null  $priceOutletId  Gerai yang harganya ikut ditampilkan. Null: tanpa harga.
     */
    public function __construct(
        public ?string $search = null,
        public ?int $categoryId = null,
        public ?bool $isActive = null,
        public ?int $priceOutletId = null,
        public int $perPage = 15,
    ) {}
}
