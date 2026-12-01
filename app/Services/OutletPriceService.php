<?php

namespace App\Services;

use App\DTOs\OutletPriceFilters;
use App\DTOs\PriceUpsertResult;
use App\Models\Outlet;
use App\Models\Product;
use App\Repositories\Contracts\OutletPriceRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Harga per gerai (BP-04). Setiap perubahan dicatat di audit log
 * di transaksi yang sama.
 */
class OutletPriceService
{
    public function __construct(
        private readonly OutletPriceRepositoryInterface $prices,
        private readonly AuditService $audit,
    ) {}

    public function paginate(Outlet $outlet, OutletPriceFilters $filters): LengthAwarePaginator
    {
        return $this->prices->paginateForOutlet($outlet->id, $filters);
    }

    /**
     * Isi banyak harga sekaligus. Semua baris tersimpan, atau tidak sama sekali.
     *
     * @param  array<int, int>  $prices  product_id => price
     */
    public function upsert(Outlet $outlet, array $prices): PriceUpsertResult
    {
        return DB::transaction(function () use ($outlet, $prices): PriceUpsertResult {
            $this->prices->lockOutlet($outlet->id);

            $productIds = array_keys($prices);
            $current = $this->prices->currentPrices($outlet->id, $productIds);

            $changed = [];
            $audit = [];
            $created = 0;
            $updated = 0;

            foreach ($prices as $productId => $price) {
                $old = $current[$productId] ?? null;

                if ($old === $price) {
                    continue;
                }

                $old === null ? $created++ : $updated++;
                $changed[$productId] = $price;
                $audit[$productId] = [
                    'outlet_id' => $outlet->id,
                    'product_id' => $productId,
                    'old_price' => $old,
                    'new_price' => $price,
                ];
            }

            $this->prices->upsert($outlet->id, $changed);
            $this->audit->recordMany('price.updated', Product::class, $audit);

            return new PriceUpsertResult(
                created: $created,
                updated: $updated,
                unchanged: count($prices) - $created - $updated,
                prices: $this->prices->productsWithPrice($outlet->id, $productIds),
            );
        });
    }

    /**
     * Hapus harga, sehingga produk berhenti dijual di gerai ini.
     */
    public function delete(Outlet $outlet, Product $product): void
    {
        DB::transaction(function () use ($outlet, $product): void {
            $this->prices->lockOutlet($outlet->id);

            $price = $this->prices->find($outlet->id, $product->id)
                ?? throw (new ModelNotFoundException)->setModel(Product::class, [$product->id]);

            $this->prices->delete($price);

            $this->audit->record('price.deleted', $product, [
                'outlet_id' => $outlet->id,
                'product_id' => $product->id,
                'old_price' => $price->price,
            ]);
        });
    }
}
