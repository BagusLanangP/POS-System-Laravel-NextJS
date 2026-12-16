<?php

namespace App\Services;

use App\Exceptions\BarcodeTakenException;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Repositories\Contracts\ProductRepositoryInterface;
use App\Support\QueryErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Barcode unik global, dan setiap produk yang punya barcode selalu punya
 * tepat satu barcode utama. Perubahan barcode utama mengunci baris produk
 * supaya dua request bersamaan tidak melanggar partial unique index.
 */
class ProductBarcodeService
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly AuditService $audit,
    ) {}

    public function assertAvailable(string $barcode): void
    {
        $existing = $this->products->findBarcode($barcode);

        if ($existing !== null) {
            throw new BarcodeTakenException(sprintf(
                'Barcode %s sudah dipakai produk %s %s.',
                $barcode,
                $existing->product->sku,
                $existing->product->name,
            ));
        }
    }

    public function add(Product $product, string $barcode, bool $isPrimary): ProductBarcode
    {
        $this->assertAvailable($barcode);

        try {
            return DB::transaction(function () use ($product, $barcode, $isPrimary): ProductBarcode {
                $this->products->lockForBarcodeChange($product);

                $hasPrimary = $this->products->hasPrimaryBarcode($product);

                if ($isPrimary && $hasPrimary) {
                    $this->products->clearPrimaryBarcode($product);
                }

                $created = $this->products->addBarcode($product, $barcode, $isPrimary || ! $hasPrimary);

                $this->audit->record('barcode.added', $created, [
                    'product_id' => $product->id,
                    'barcode' => $created->barcode,
                    'is_primary' => (bool) $created->is_primary,
                ]);

                return $created;
            });
        } catch (QueryException $e) {
            if (QueryErrors::isUniqueViolation($e, 'product_barcodes_barcode_unique')) {
                throw new BarcodeTakenException;
            }

            throw $e;
        }
    }

    public function makePrimary(ProductBarcode $barcode): ProductBarcode
    {
        return DB::transaction(function () use ($barcode): ProductBarcode {
            $this->products->lockForBarcodeChange($barcode->product);

            $barcode->refresh();
            if (! $barcode->is_primary) {
                $this->products->clearPrimaryBarcode($barcode->product);
                $this->products->markPrimary($barcode);

                $this->audit->record('barcode.primary_changed', $barcode, [
                    'product_id' => $barcode->product_id,
                    'barcode' => $barcode->barcode,
                ]);
            }

            return $barcode;
        });
    }

    public function delete(ProductBarcode $barcode): void
    {
        DB::transaction(function () use ($barcode): void {
            $product = $barcode->product;
            $this->products->lockForBarcodeChange($product);

            $barcode->refresh();
            $wasPrimary = $barcode->is_primary;
            $barcode->delete();

            $this->audit->record('barcode.deleted', $barcode, [
                'product_id' => $product->id,
                'barcode' => $barcode->barcode,
                'was_primary' => (bool) $wasPrimary,
            ]);

            if ($wasPrimary) {
                $this->products->promoteOldestBarcode($product);
            }
        });
    }
}
