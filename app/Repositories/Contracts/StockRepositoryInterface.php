<?php

namespace App\Repositories\Contracts;

use App\DTOs\StockFilters;
use App\DTOs\StockMovementFilters;
use App\Models\Outlet;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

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
     * Jumlah produk per status, menurut pencarian dan kategori. Saringan status diabaikan.
     *
     * @return array<string, int> nilai StockStatus => jumlah
     */
    public function stockStatusCounts(Outlet $outlet, StockFilters $filters): array;

    /**
     * Daftar stok gerai: satu baris per produk (produk tanpa saldo tampil
     * qty 0 dan avg_cost 0). Tiap item StockBalance dengan relasi `product` dan
     * `insight` terisi (belum tentu ada barisnya di database).
     *
     * @param  int  $total  jumlah baris yang cocok, dari stockStatusCounts
     * @return LengthAwarePaginator<int, StockBalance>
     */
    public function paginateBalances(Outlet $outlet, StockFilters $filters, int $total): LengthAwarePaginator;

    /** Batas stok produk di gerai ini (baris dikunci), atau null. */
    public function minimum(int $outletId, int $productId): ?int;

    /** Null menghapus batas. */
    public function saveMinimum(int $outletId, int $productId, ?int $minQty): void;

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

    /**
     * Pasangan gerai-produk yang saldonya (stock_balances.qty) tidak sama dengan
     * Σ stock_movements.qty_change. Termasuk ledger tanpa baris saldo
     * (balance_qty 0) dan saldo tanpa mutasi (ledger_qty 0). Urut gerai, produk.
     *
     * @return BaseCollection<int, object{outlet_id: int, product_id: int, outlet_code: string, sku: string, balance_qty: int, ledger_qty: int}>
     */
    public function ledgerMismatches(?int $outletId): BaseCollection;
}
