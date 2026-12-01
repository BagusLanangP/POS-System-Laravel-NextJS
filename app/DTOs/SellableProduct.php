<?php

namespace App\DTOs;

use App\Models\Product;

/**
 * Produk yang sudah lolos semua syarat jual di satu gerai:
 * ada, aktif, dan punya harga di gerai tersebut.
 */
final readonly class SellableProduct
{
    public function __construct(
        public Product $product,
        public int $outletId,
        public int $price,
        public ?string $barcode = null,
    ) {}
}
