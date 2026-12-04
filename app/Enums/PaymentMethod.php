<?php

namespace App\Enums;

/**
 * Metode bayar. QRIS dan EDC disimulasikan di MVP: kasir mengetik nomor
 * referensi dari aplikasi QRIS / slip EDC.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Qris = 'qris';
    case Edc = 'edc';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Tunai',
            self::Qris => 'QRIS',
            self::Edc => 'EDC',
        };
    }
}
