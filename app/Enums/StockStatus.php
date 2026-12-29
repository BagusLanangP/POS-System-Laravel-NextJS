<?php

namespace App\Enums;

/**
 * Status stok satu produk di satu gerai. Dihitung oleh StockMonitorQuery, tidak disimpan.
 */
enum StockStatus: string
{
    case Negative = 'negative';
    /** Stok 0 dan masih dijual (terjual belakangan ini atau punya batas sendiri). */
    case Out = 'out';
    /** Stok 0 dan tidak dijual lagi. */
    case Empty = 'empty';
    case Critical = 'critical';
    /** Ada stok tetapi lama tidak terjual. */
    case Idle = 'idle';
    case Safe = 'safe';

    /**
     * Status yang perlu dicek kepala toko.
     *
     * @return list<self>
     */
    public static function attention(): array
    {
        return [self::Negative, self::Out, self::Critical];
    }
}
