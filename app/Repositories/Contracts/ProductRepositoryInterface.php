<?php

namespace App\Repositories\Contracts;

use App\DTOs\ProductFilters;
use App\Models\Product;
use App\Models\ProductBarcode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ProductRepositoryInterface extends RepositoryInterface
{
    /**
     * Kalau $filters->priceOutletId diisi, setiap produk membawa atribut
     * `price` (null kalau belum ada harga di gerai itu).
     */
    public function paginate(ProductFilters $filters): LengthAwarePaginator;

    public function skuExists(string $sku): bool;

    /**
     * Satu query untuk lookup kasir: produk beserta atribut `price` di gerai
     * tersebut (null kalau belum ada harga). Cari lewat barcode atau ID.
     */
    public function findWithPriceByBarcode(string $barcode, int $outletId): ?Product;

    public function findWithPriceById(int $productId, int $outletId): ?Product;

    /**
     * Barcode beserta produk pemiliknya.
     */
    public function findBarcode(string $barcode): ?ProductBarcode;

    /**
     * Kunci baris produk sampai transaksi selesai. Dipakai sebelum mengubah
     * barcode utama, supaya dua perubahan bersamaan tidak bentrok.
     */
    public function lockForBarcodeChange(Product $product): void;

    public function addBarcode(Product $product, string $barcode, bool $isPrimary): ProductBarcode;

    public function hasPrimaryBarcode(Product $product): bool;

    public function clearPrimaryBarcode(Product $product): void;

    public function markPrimary(ProductBarcode $barcode): void;

    /**
     * Jadikan barcode yang paling lama dibuat sebagai utama, kalau ada.
     */
    public function promoteOldestBarcode(Product $product): void;
}
