<?php

namespace App\Repositories\Eloquent;

use App\DTOs\ProductFilters;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Repositories\Contracts\ProductRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProductRepository extends BaseRepository implements ProductRepositoryInterface
{
    protected function model(): Model
    {
        return new Product;
    }

    public function paginate(ProductFilters $filters): LengthAwarePaginator
    {
        return Product::query()
            ->select('products.*')
            ->with(['category', 'barcodes'])
            ->when($filters->priceOutletId !== null, fn (Builder $query) => $query
                ->leftJoin('outlet_prices', fn ($join) => $join
                    ->on('outlet_prices.product_id', '=', 'products.id')
                    ->where('outlet_prices.outlet_id', $filters->priceOutletId))
                ->addSelect('outlet_prices.price as price'))
            ->when($filters->search !== null, fn (Builder $query) => $this->applySearch($query, $filters->search))
            ->when($filters->categoryId !== null, fn (Builder $query) => $query->where('products.category_id', $filters->categoryId))
            ->when($filters->isActive !== null, fn (Builder $query) => $query->where('products.is_active', $filters->isActive))
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->paginate($filters->perPage);
    }

    /**
     * Nama mengandung teks (tidak peka huruf besar/kecil), SKU diawali teks,
     * atau barcode sama persis.
     */
    private function applySearch(Builder $query, string $search): void
    {
        $like = addcslashes($search, '%_\\');

        $query->where(fn (Builder $q) => $q
            ->where('products.name', 'ILIKE', "%{$like}%")
            ->orWhere('products.sku', 'ILIKE', "{$like}%")
            ->orWhereExists(fn ($sub) => $sub
                ->selectRaw('1')
                ->from('product_barcodes')
                ->whereColumn('product_barcodes.product_id', 'products.id')
                ->where('product_barcodes.barcode', $search)));
    }

    public function findWithPriceByBarcode(string $barcode, int $outletId): ?Product
    {
        return $this->withPriceAt($outletId)
            ->join('product_barcodes', 'product_barcodes.product_id', '=', 'products.id')
            ->where('product_barcodes.barcode', $barcode)
            ->first();
    }

    public function findWithPriceById(int $productId, int $outletId): ?Product
    {
        return $this->withPriceAt($outletId)->where('products.id', $productId)->first();
    }

    /**
     * @return Builder<Product>
     */
    private function withPriceAt(int $outletId): Builder
    {
        return Product::query()
            ->select('products.*', 'outlet_prices.price as price')
            ->leftJoin('outlet_prices', fn ($join) => $join
                ->on('outlet_prices.product_id', '=', 'products.id')
                ->where('outlet_prices.outlet_id', $outletId));
    }

    public function skuExists(string $sku): bool
    {
        return Product::query()->where('sku', $sku)->exists();
    }

    public function findBarcode(string $barcode): ?ProductBarcode
    {
        return ProductBarcode::query()->with('product')->where('barcode', $barcode)->first();
    }

    public function lockForBarcodeChange(Product $product): void
    {
        Product::query()->whereKey($product->id)->lockForUpdate()->first();
    }

    public function addBarcode(Product $product, string $barcode, bool $isPrimary): ProductBarcode
    {
        /** @var ProductBarcode */
        return $product->barcodes()->create(['barcode' => $barcode, 'is_primary' => $isPrimary]);
    }

    public function hasPrimaryBarcode(Product $product): bool
    {
        return ProductBarcode::query()->where('product_id', $product->id)->where('is_primary', true)->exists();
    }

    public function clearPrimaryBarcode(Product $product): void
    {
        ProductBarcode::query()
            ->where('product_id', $product->id)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);
    }

    public function markPrimary(ProductBarcode $barcode): void
    {
        $barcode->forceFill(['is_primary' => true])->save();
    }

    public function promoteOldestBarcode(Product $product): void
    {
        ProductBarcode::query()
            ->where('product_id', $product->id)
            ->orderBy('id')
            ->first()
            ?->forceFill(['is_primary' => true])
            ->save();
    }
}
