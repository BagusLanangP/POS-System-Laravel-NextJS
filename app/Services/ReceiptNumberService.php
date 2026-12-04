<?php

namespace App\Services;

use App\Models\Outlet;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Nomor struk unik per gerai per hari bisnis, contoh DPS01-20261204-00042.
 * Penghitungnya satu query atomik di receipt_sequences, jadi dua kasir yang
 * bayar bersamaan tidak pernah mendapat nomor yang sama. Panggil di dalam
 * transaksi penjualan supaya nomor ikut batal kalau penjualan gagal.
 */
class ReceiptNumberService
{
    public function next(Outlet $outlet, CarbonInterface $businessDate): string
    {
        $row = DB::selectOne(
            'INSERT INTO receipt_sequences (outlet_id, business_date, last_number) VALUES (?, ?, 1)
             ON CONFLICT (outlet_id, business_date)
             DO UPDATE SET last_number = receipt_sequences.last_number + 1
             RETURNING last_number',
            [$outlet->id, $businessDate->toDateString()],
        );

        return sprintf('%s-%s-%05d', $outlet->code, $businessDate->format('Ymd'), $row->last_number);
    }
}
