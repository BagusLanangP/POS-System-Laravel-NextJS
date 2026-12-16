<?php

namespace App\Repositories\Contracts;

use App\Models\CartRemoval;
use Illuminate\Support\Collection;

interface CartRemovalRepositoryInterface
{
    /**
     * Batch pembatalan yang sudah tercatat, dari daftar $batchUuids.
     *
     * @param  list<string>  $batchUuids
     * @return list<string>
     */
    public function existingBatches(array $batchUuids): array;

    /**
     * Simpan baris baru; baris dengan client_uuid yang sudah ada diabaikan.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return int jumlah baris yang benar-benar tersimpan
     */
    public function insertIgnoringDuplicates(array $rows): int;

    /**
     * @return array{removal_count: int, cancel_count: int, removal_total: int}
     */
    public function totalsForShift(int $shiftId): array;

    /**
     * Ringkasan satu gerai pada satu business_date, satu baris per kasir.
     *
     * @return Collection<int, \stdClass> key: cashier_id
     */
    public function totalsByCashier(int $outletId, string $date): Collection;

    /**
     * Rincian satu gerai pada satu business_date, terbaru dulu, produk dan kasir dimuat.
     *
     * @return Collection<int, CartRemoval>
     */
    public function listForDate(int $outletId, string $date, ?int $cashierId): Collection;
}
