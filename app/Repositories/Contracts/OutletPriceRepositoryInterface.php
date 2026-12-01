<?php

namespace App\Repositories\Contracts;

use App\DTOs\OutletPriceFilters;
use App\Models\OutletPrice;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface OutletPriceRepositoryInterface
{
    /**
     * Produk aktif beserta atribut `price` (null kalau belum ada harga).
     */
    public function paginateForOutlet(int $outletId, OutletPriceFilters $filters): LengthAwarePaginator;

    /**
     * @param  list<int>  $productIds
     * @return Collection<int, Product>
     */
    public function productsWithPrice(int $outletId, array $productIds): Collection;

    /**
     * Serialisasikan perubahan harga di satu gerai sampai transaksi selesai,
     * supaya harga lama yang dibaca untuk audit tidak didahului request lain.
     */
    public function lockOutlet(int $outletId): void;

    /**
     * @param  list<int>  $productIds
     * @return array<int, int> product_id => price
     */
    public function currentPrices(int $outletId, array $productIds): array;

    /**
     * @param  array<int, int>  $prices  product_id => price
     */
    public function upsert(int $outletId, array $prices): void;

    public function find(int $outletId, int $productId): ?OutletPrice;

    public function delete(OutletPrice $price): void;
}
