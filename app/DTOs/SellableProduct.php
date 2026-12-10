<?php

namespace App\DTOs;

use App\Models\Product;
use App\Models\Promo;

/**
 * Produk yang sudah lolos semua syarat jual di satu gerai:
 * ada, aktif, dan punya harga di gerai tersebut.
 *
 * `stock` hanya informasi saldo gerai (boleh 0 atau negatif), tidak
 * pernah menghalangi penjualan.
 */
final readonly class SellableProduct
{
    public function __construct(
        public Product $product,
        public int $outletId,
        public int $price,
        public int $stock,
        public ?string $barcode = null,
        public ?Promo $promo = null,
        /** Potongan per unit dari promo yang sedang berjalan. */
        public int $discount = 0,
    ) {}
}
