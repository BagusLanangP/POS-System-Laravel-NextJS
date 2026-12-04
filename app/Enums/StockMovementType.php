<?php

namespace App\Enums;

/**
 * Jenis mutasi stok (kolom stock_movements.type).
 */
enum StockMovementType: string
{
    case Sale = 'sale';
    case Void = 'void';
    case Adjustment = 'adjustment';
    case Initial = 'initial';
    case Receive = 'receive';
}
