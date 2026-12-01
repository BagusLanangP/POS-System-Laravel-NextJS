<?php

namespace App\Http\Requests\Product;

/**
 * Format barcode: huruf atau angka tanpa spasi, maksimal 50 karakter.
 * Panjang EAN tidak dipaksakan karena toko bisa memakai barcode internal.
 */
final class BarcodeRules
{
    /**
     * @return list<string>
     */
    public static function format(): array
    {
        return ['string', 'max:50', 'regex:/^[A-Za-z0-9]+$/'];
    }
}
