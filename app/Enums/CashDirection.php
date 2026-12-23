<?php

namespace App\Enums;

enum CashDirection: string
{
    case In = 'in';
    case Out = 'out';

    /** Pengaruh nominal terhadap kas seharusnya di laci. */
    public function signed(int $amount): int
    {
        return $this === self::In ? $amount : -$amount;
    }
}
