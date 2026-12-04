<?php

namespace App\Repositories\Contracts;

use App\Models\Shift;

interface ShiftRepositoryInterface
{
    /**
     * Shift terbuka milik kasir. Dengan $lock, baris dikunci FOR UPDATE
     * (harus di dalam transaksi).
     */
    public function findOpenForCashier(int $cashierId, bool $lock = false): ?Shift;

    /**
     * Kunci shift FOR UPDATE dan kembalikan datanya yang terbaru.
     */
    public function lockById(int $id): Shift;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Shift;

    public function save(Shift $shift): void;

    /**
     * Tambah expected_cash secara atomik (UPDATE … SET expected_cash = expected_cash + ?).
     */
    public function addExpectedCash(Shift $shift, int $amount): void;
}
