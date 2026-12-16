<?php

namespace App\Enums;

/**
 * Jenis pengurangan isi keranjang sebelum dibayar (lihat docs/features/sales-kasir.md).
 */
enum CartRemovalKind: string
{
    /** Satu baris dihapus dari keranjang. */
    case LineRemoved = 'line_removed';
    /** Qty satu baris dikurangi (5 → 3 tercatat 2). */
    case QtyReduced = 'qty_reduced';
    /** Seluruh keranjang dibatalkan; semua barisnya punya batch_uuid yang sama. */
    case CartCancelled = 'cart_cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
