<?php

namespace App\Repositories\Contracts;

use App\DTOs\StockFilters;
use App\DTOs\StockMovementFilters;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface StockRepositoryInterface
{
    /**
     * Kunci saldo stok (SELECT … FOR UPDATE, urut product_id supaya tidak deadlock).
     * Baris yang belum ada dibuat dulu dengan qty 0 dan avg_cost 0.
     *
     * @param  list<int>  $productIds
     * @return array<int, StockBalance> product_id => saldo
     */
    public function lockBalances(int $outletId, array $productIds): array;

    /**
     * Produk yang sudah punya mutasi stok di gerai ini.
     *
     * @param  list<int>  $productIds
     * @return list<int>
     */
    public function productIdsWithMovements(int $outletId, array $productIds): array;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createMovement(array $attributes): void;

    public function saveBalance(StockBalance $balance): void;

    /**
     * Saldo beberapa produk beserta relasi `product`, urut product_id.
     *
     * @param  list<int>  $productIds
     * @return Collection<int, StockBalance>
     */
    public function balancesWithProduct(int $outletId, array $productIds): Collection;

    /**
     * Daftar stok gerai: satu baris per produk (produk tanpa saldo tampil
     * qty 0 dan avg_cost 0), urut nama. Tiap item StockBalance dengan relasi
     * `product` terisi (belum tentu ada barisnya di database).
     *
     * @return LengthAwarePaginator<int, StockBalance>
     */
    public function paginateBalances(int $outletId, StockFilters $filters): LengthAwarePaginator;

    /**
     * Σ max(qty, 0) × avg_cost atas produk aktif di gerai ini.
     */
    public function totalStockValue(int $outletId): int;

    /**
     * Riwayat mutasi gerai, terbaru dulu, dengan relasi `product` dan `creator`.
     *
     * @return LengthAwarePaginator<int, StockMovement>
     */
    public function paginateMovements(int $outletId, StockMovementFilters $filters): LengthAwarePaginator;
}
