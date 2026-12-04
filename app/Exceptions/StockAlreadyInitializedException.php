<?php

namespace App\Exceptions;

use App\Models\Product;

class StockAlreadyInitializedException extends DomainException
{
    /**
     * @param  list<int>  $productIds  produk yang sudah punya mutasi stok
     */
    public function __construct(public readonly array $productIds)
    {
        $skus = Product::query()
            ->whereIn('id', $productIds)
            ->orderBy('sku')
            ->pluck('sku')
            ->implode(', ');

        parent::__construct(
            "Stok awal hanya bisa diisi sekali. Produk berikut sudah punya riwayat stok: {$skus}. Gunakan stock opname untuk koreksi."
        );
    }

    public function errorCode(): string
    {
        return 'STOCK_ALREADY_INITIALIZED';
    }

    public function status(): int
    {
        return 422;
    }
}
