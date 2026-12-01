<?php

namespace App\Enums;

/**
 * Satuan jual (BP-03). Qty masih bilangan bulat (keputusan terbuka Q1),
 * jadi produk ber-kg untuk sementara dijual per 1 kg.
 */
enum Unit: string
{
    case Pcs = 'pcs';
    case Box = 'box';
    case Pack = 'pack';
    case Kg = 'kg';
}
