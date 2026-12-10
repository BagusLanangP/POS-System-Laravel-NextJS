<?php

namespace App\Services;

use App\DTOs\SellableProduct;
use App\Exceptions\BarcodeNotFoundException;
use App\Exceptions\PriceNotSetException;
use App\Exceptions\ProductInactiveException;
use App\Exceptions\ProductNotFoundException;
use App\Models\Product;
use App\Repositories\Contracts\ProductRepositoryInterface;
use App\Repositories\Contracts\PromoRepositoryInterface;

/**
 * Satu-satunya tempat yang menentukan apakah produk bisa dijual di suatu
 * gerai. Dipakai oleh lookup kasir sekarang, dan SaleService di Fase 6,
 * supaya scan dan checkout memakai aturan yang sama.
 *
 * Urutan pengecekan: ada → aktif → punya harga di gerai ini.
 */
class ProductLookupService
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly PromoRepositoryInterface $promos,
    ) {}

    public function byBarcode(string $barcode, int $outletId): SellableProduct
    {
        $product = $this->products->findWithPriceByBarcode($barcode, $outletId)
            ?? throw new BarcodeNotFoundException;

        return $this->sellable($product, $outletId, $barcode);
    }

    public function byProductId(int $productId, int $outletId): SellableProduct
    {
        $product = $this->products->findWithPriceById($productId, $outletId)
            ?? throw new ProductNotFoundException;

        return $this->sellable($product, $outletId);
    }

    private function sellable(Product $product, int $outletId, ?string $barcode = null): SellableProduct
    {
        if (! $product->is_active) {
            throw new ProductInactiveException;
        }

        $price = $product->getAttribute('price');
        if ($price === null) {
            throw new PriceNotSetException;
        }

        $promo = $this->promos->findRunning($product->id, $outletId);

        return new SellableProduct(
            $product,
            $outletId,
            (int) $price,
            (int) $product->getAttribute('stock'),
            $barcode,
            $promo,
            $promo?->discountFor((int) $price) ?? 0,
        );
    }
}
