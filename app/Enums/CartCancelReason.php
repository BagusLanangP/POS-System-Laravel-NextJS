<?php

namespace App\Enums;

/**
 * Alasan opsional saat seluruh keranjang dibatalkan.
 */
enum CartCancelReason: string
{
    case CustomerCancelled = 'customer_cancelled';
    case InsufficientMoney = 'insufficient_money';
    case InputError = 'input_error';
    /** Transaksi yang ditahan (hold) lalu dibuang. */
    case HoldDiscarded = 'hold_discarded';
}
