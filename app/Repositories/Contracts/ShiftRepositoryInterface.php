<?php

namespace App\Repositories\Contracts;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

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

    /**
     * Shift terbaru dulu, dengan cashier dan outlet dimuat. $outletId null = semua gerai.
     *
     * @return LengthAwarePaginator<int, Shift>
     */
    public function paginate(?int $outletId, ?ShiftStatus $status, int $perPage): LengthAwarePaginator;

    /**
     * Ringkasan penjualan completed di shift ini.
     *
     * @return array{sales_count: int, void_count: int, change_out: int, totals_by_method: array<string, int>}
     */
    public function salesTotals(Shift $shift): array;
}
