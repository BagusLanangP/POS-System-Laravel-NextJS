<?php

namespace App\DTOs;

use App\Enums\StockStatus;
use Carbon\CarbonImmutable;

/**
 * Hasil hitungan monitoring untuk satu baris daftar stok.
 */
final readonly class StockInsight
{
    public function __construct(
        public StockStatus $status,
        /** Null = belum cukup riwayat, atau tidak ada penjualan. */
        public ?float $dailySales,
        public ?float $daysLeft,
        /** Batas khusus produk ini di gerai ini. */
        public ?int $minQty,
        public ?CarbonImmutable $lastCountedAt,
        public bool $hasMovements,
    ) {}
}
