<?php

namespace App\Enums;

/**
 * Urutan daftar stok.
 */
enum StockSort: string
{
    case Name = 'name';
    case Urgent = 'urgent';
    case Qty = 'qty';
    case LastCounted = 'last_counted';
}
