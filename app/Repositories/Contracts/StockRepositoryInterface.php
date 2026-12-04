<?php

namespace App\Repositories\Contracts;

use App\Models\StockBalance;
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
}
