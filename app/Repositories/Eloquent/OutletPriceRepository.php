<?php

namespace App\Repositories\Eloquent;

use App\DTOs\OutletPriceFilters;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Repositories\Contracts\OutletPriceRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OutletPriceRepository implements OutletPriceRepositoryInterface
{
    public function paginateForOutlet(int $outletId, OutletPriceFilters $filters): LengthAwarePaginator
    {
        return $this->withPrice($outletId)
            ->where('products.is_active', true)
            ->when($filters->missingOnly, fn (Builder $query) => $query->whereNull('outlet_prices.id'))
            ->when($filters->search !== null, function (Builder $query) use ($filters): void {
                $like = addcslashes($filters->search, '%_\\');
                $query->where(fn (Builder $q) => $q
                    ->where('products.name', 'ILIKE', "%{$like}%")
                    ->orWhere('products.sku', 'ILIKE', "{$like}%"));
            })
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->paginate($filters->perPage);
    }

    public function productsWithPrice(int $outletId, array $productIds): Collection
    {
        return $this->withPrice($outletId)
            ->whereIn('products.id', $productIds)
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->get();
    }

    /**
     * @return Builder<Product>
     */
    private function withPrice(int $outletId): Builder
    {
        return Product::query()
            ->select('products.*', 'outlet_prices.price as price', 'outlet_prices.updated_at as price_updated_at')
            ->leftJoin('outlet_prices', fn ($join) => $join
                ->on('outlet_prices.product_id', '=', 'products.id')
                ->where('outlet_prices.outlet_id', $outletId));
    }

    public function lockOutlet(int $outletId): void
    {
        DB::statement("SELECT pg_advisory_xact_lock(hashtext('outlet_prices'), ?::int)", [$outletId]);
    }

    public function currentPrices(int $outletId, array $productIds): array
    {
        return OutletPrice::query()
            ->where('outlet_id', $outletId)
            ->whereIn('product_id', $productIds)
            ->pluck('price', 'product_id')
            ->map(fn ($price): int => (int) $price)
            ->all();
    }

    public function upsert(int $outletId, array $prices): void
    {
        if ($prices === []) {
            return;
        }

        $rows = [];
        foreach ($prices as $productId => $price) {
            $rows[] = ['outlet_id' => $outletId, 'product_id' => $productId, 'price' => $price];
        }

        // INSERT … ON CONFLICT (outlet_id, product_id) DO UPDATE.
        // Eloquent mengisi created_at/updated_at sendiri.
        OutletPrice::query()->upsert($rows, ['outlet_id', 'product_id'], ['price']);
    }

    public function find(int $outletId, int $productId): ?OutletPrice
    {
        return OutletPrice::query()
            ->where('outlet_id', $outletId)
            ->where('product_id', $productId)
            ->first();
    }

    public function delete(OutletPrice $price): void
    {
        $price->delete();
    }
}
