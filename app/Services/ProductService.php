<?php

namespace App\Services;

use App\DTOs\CreateProductData;
use App\DTOs\ProductFilters;
use App\Exceptions\BarcodeTakenException;
use App\Exceptions\SkuImmutableException;
use App\Exceptions\SkuTakenException;
use App\Models\Product;
use App\Repositories\Contracts\ProductRepositoryInterface;
use App\Support\AuditDiff;
use App\Support\QueryErrors;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Aturan produk (BP-03):
 * - SKU unik dan tidak bisa diubah setelah produk dibuat.
 * - Produk tidak dihapus, hanya dinonaktifkan.
 * - Produk yang punya barcode selalu punya tepat satu barcode utama.
 */
class ProductService
{
    /**
     * Field yang perubahannya dicatat di audit product.updated.
     */
    private const AUDITED_FIELDS = ['name', 'category_id', 'unit', 'is_active'];

    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly ProductBarcodeService $barcodes,
        private readonly AuditService $audit,
    ) {}

    public function paginate(ProductFilters $filters): LengthAwarePaginator
    {
        return $this->products->paginate($filters);
    }

    public function create(CreateProductData $data): Product
    {
        if ($this->products->skuExists($data->sku)) {
            throw new SkuTakenException;
        }

        foreach ($data->barcodes as $barcode) {
            $this->barcodes->assertAvailable($barcode['barcode']);
        }

        // Tanpa barcode yang ditandai utama, barcode pertama menjadi utama.
        $primaryIndex = array_search(true, array_column($data->barcodes, 'is_primary'), true);
        $primaryIndex = $primaryIndex === false ? 0 : $primaryIndex;

        try {
            return DB::transaction(function () use ($data, $primaryIndex): Product {
                /** @var Product $product */
                $product = $this->products->create([
                    'sku' => $data->sku,
                    'name' => $data->name,
                    'category_id' => $data->categoryId,
                    'unit' => $data->unit,
                ]);

                foreach ($data->barcodes as $index => $barcode) {
                    $this->products->addBarcode($product, $barcode['barcode'], $index === $primaryIndex);
                }

                $product->load(['category', 'barcodes']);

                $this->audit->record('product.created', $product, [
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'category_id' => $product->category_id,
                    'unit' => $product->unit instanceof \BackedEnum ? $product->unit->value : $product->unit,
                    'barcodes' => $product->barcodes->pluck('barcode')->all(),
                ]);

                return $product;
            });
        } catch (QueryException $e) {
            // SKU atau barcode dipakai request lain di antara pengecekan dan penyimpanan.
            throw match (true) {
                QueryErrors::isUniqueViolation($e, 'products_sku_unique') => new SkuTakenException,
                QueryErrors::isUniqueViolation($e, 'product_barcodes_barcode_unique') => new BarcodeTakenException,
                default => $e,
            };
        }
    }

    /**
     * @param  array<string, mixed>  $attributes  name, category_id, unit, is_active, dan sku (harus sama)
     */
    public function update(Product $product, array $attributes): Product
    {
        if (array_key_exists('sku', $attributes) && $attributes['sku'] !== $product->sku) {
            throw new SkuImmutableException;
        }
        unset($attributes['sku']);

        return DB::transaction(function () use ($product, $attributes): Product {
            $before = $product->only(self::AUDITED_FIELDS);

            /** @var Product $product */
            $product = $this->products->update($product, $attributes);

            $changes = AuditDiff::between($before, $product->only(self::AUDITED_FIELDS), self::AUDITED_FIELDS);
            if ($changes !== null) {
                $this->audit->record('product.updated', $product, $changes);
            }

            return $product->load(['category', 'barcodes']);
        });
    }
}
