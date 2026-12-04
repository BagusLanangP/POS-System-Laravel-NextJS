<?php

namespace App\DTOs;

/**
 * Satu baris keranjang dari kasir. Harga tidak dikirim client.
 */
final readonly class SaleItemInput
{
    public function __construct(
        public int $productId,
        public int $qty,
        public ?string $barcode = null,
    ) {}
}
