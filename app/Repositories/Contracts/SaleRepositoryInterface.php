<?php

namespace App\Repositories\Contracts;

use App\Models\Sale;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SaleRepositoryInterface
{
    public function findByClientUuid(string $clientUuid): ?Sale;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Sale;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function createItems(Sale $sale, array $rows): void;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function createPayments(Sale $sale, array $rows): void;

    /**
     * @param  array<int, int>  $costByProduct  product_id => unit_cost
     */
    public function setItemCosts(Sale $sale, array $costByProduct): void;

    /**
     * Transaksi terbaru dulu, dengan outlet dan cashier dimuat. Filter null = tidak dibatasi.
     *
     * @return LengthAwarePaginator<int, Sale>
     */
    public function paginate(?int $outletId, ?int $cashierId, ?int $shiftId, int $perPage): LengthAwarePaginator;

    public function lockById(int $id): Sale;

    /**
     * Isi kolom void (status, voided_at, voided_by, void_approved_by, void_reason) sekaligus.
     */
    public function markVoided(Sale $sale, int $voidedBy, int $approvedBy, string $reason): void;
}
