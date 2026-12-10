<?php

namespace App\Repositories\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

interface ReportRepositoryInterface
{
    /**
     * Angka penjualan satu gerai pada satu business_date, satu baris per kasir.
     *
     * @return Collection<int, \stdClass> key: cashier_id
     */
    public function salesByCashier(int $outletId, string $date): Collection;

    /**
     * Shift gerai yang dibuka di rentang [$from, $until), satu baris per kasir.
     *
     * @return Collection<int, \stdClass> key: cashier_id
     */
    public function shiftsByCashier(int $outletId, CarbonInterface $from, CarbonInterface $until): Collection;
}
