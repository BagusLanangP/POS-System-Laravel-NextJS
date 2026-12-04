<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Pencarian produk yang sama di semua daftar (master produk, stok).
 * Query harus berbasis tabel `products`.
 */
final class ProductSearch
{
    /**
     * Nama mengandung teks (tidak peka huruf besar/kecil), SKU diawali teks,
     * atau barcode sama persis.
     *
     * @param  Builder<*>  $query
     */
    public static function apply(Builder $query, string $search): void
    {
        $like = addcslashes($search, '%_\\');

        $query->where(fn (Builder $q) => $q
            ->where('products.name', 'ILIKE', "%{$like}%")
            ->orWhere('products.sku', 'ILIKE', "{$like}%")
            ->orWhereExists(fn ($sub) => $sub
                ->selectRaw('1')
                ->from('product_barcodes')
                ->whereColumn('product_barcodes.product_id', 'products.id')
                ->where('product_barcodes.barcode', $search)));
    }
}
