<?php

namespace Database\Seeders;

use App\Enums\Unit;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\ProductBarcode;
use Illuminate\Database\Seeder;

/**
 * Kategori, produk, barcode, dan harga demo untuk gerai DPS01.
 * "Gula Pasir 1kg" sengaja tidak diberi harga, untuk mencoba
 * PRICE_NOT_SET dan GET /outlets/{id}/prices?missing=1.
 */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $outlet = Outlet::query()->where('code', 'DPS01')->firstOrFail();

        $drinks = Category::query()->create(['name' => 'Minuman']);
        $food = Category::query()->create(['name' => 'Makanan']);

        $categories = [
            'soft' => Category::query()->create(['name' => 'Minuman Ringan', 'parent_id' => $drinks->id]),
            'water' => Category::query()->create(['name' => 'Air Mineral', 'parent_id' => $drinks->id]),
            'snack' => Category::query()->create(['name' => 'Makanan Ringan', 'parent_id' => $food->id]),
            'staple' => Category::query()->create(['name' => 'Sembako', 'parent_id' => $food->id]),
        ];

        // [sku, nama, kategori, satuan, barcode, harga di DPS01]
        $products = [
            ['MNM-0001', 'Teh Botol 350ml', 'soft', Unit::Pcs, '8996001600146', 5000],
            ['MNM-0002', 'Kopi Kaleng 240ml', 'soft', Unit::Pcs, '8996001600269', 8500],
            ['MNM-0003', 'Air Mineral 600ml', 'water', Unit::Pcs, '8886008101053', 4000],
            ['MNM-0004', 'Air Mineral 1500ml', 'water', Unit::Pcs, '8886008101091', 7000],
            ['SNK-0001', 'Keripik Kentang 68g', 'snack', Unit::Pcs, '8992760221028', 11500],
            ['SNK-0002', 'Biskuit Kelapa Isi 10', 'snack', Unit::Pack, '8996001302118', 15000],
            ['SBK-0001', 'Beras Premium 5kg', 'staple', Unit::Pack, '8991111000015', 78000],
            ['SBK-0002', 'Gula Pasir 1kg', 'staple', Unit::Kg, '8992222000017', null],
        ];

        foreach ($products as [$sku, $name, $category, $unit, $barcode, $price]) {
            $product = Product::query()->create([
                'sku' => $sku,
                'name' => $name,
                'category_id' => $categories[$category]->id,
                'unit' => $unit,
            ]);

            ProductBarcode::query()->create([
                'product_id' => $product->id,
                'barcode' => $barcode,
                'is_primary' => true,
            ]);

            if ($price !== null) {
                OutletPrice::query()->create([
                    'outlet_id' => $outlet->id,
                    'product_id' => $product->id,
                    'price' => $price,
                ]);
            }
        }
    }
}
