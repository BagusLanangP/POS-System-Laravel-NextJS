<?php

namespace Database\Seeders;

use App\DTOs\StockLine;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Enums\Unit;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockReceiptService;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Kategori, produk, barcode, dan harga demo untuk gerai DPS01.
 * "Gula Pasir 1kg" sengaja tidak diberi harga, untuk mencoba
 * PRICE_NOT_SET dan GET /outlets/{id}/prices?missing=1.
 *
 * Stok demo DPS01: stok awal dengan modal, satu penerimaan Teh Botol dengan
 * modal lebih tinggi (modal rata-rata jadi 3.600, bukan 3.500 atau 3.800),
 * dan Gula Pasir sengaja minus untuk mencoba filter ?negative=1.
 */
class MasterDataSeeder extends Seeder
{
    public function run(StockService $stock, StockReceiptService $receipts): void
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

        $ids = [];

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

            $ids[$sku] = $product->id;
        }

        $this->seedStock($outlet, $ids, $stock, $receipts);
    }

    /**
     * @param  array<string, int>  $ids  sku => product_id
     */
    private function seedStock(Outlet $outlet, array $ids, StockService $stock, StockReceiptService $receipts): void
    {
        // Mutasi stok butuh created_by: jalankan sebagai admin, lalu logout.
        Auth::login(User::query()->where('role', Role::Admin)->firstOrFail());

        try {
            // [sku => [qty, modal per unit]] — modal di bawah harga jual.
            $initial = [
                'MNM-0001' => [48, 3500],
                'MNM-0002' => [24, 6200],
                'MNM-0003' => [60, 2500],
                'MNM-0004' => [36, 4800],
                'SNK-0001' => [20, 8600],
                'SNK-0002' => [15, 11000],
                'SBK-0001' => [10, 68000],
                'SBK-0002' => [5, 14500],
            ];

            $items = [];
            foreach ($initial as $sku => [$qty, $unitCost]) {
                $items[$ids[$sku]] = ['qty' => $qty, 'unit_cost' => $unitCost];
            }
            $stock->initialize($outlet, $items);

            // 48 x 3.500 + 24 x 3.800 = 259.200 / 72 = modal rata-rata 3.600.
            $receipts->create($outlet, [
                'supplier_id' => Supplier::query()->create(['name' => 'CV Sumber Minuman'])->id,
                'document_no' => 'SJ-DEMO-0001',
                'note' => 'Data demo',
            ], [
                ['product_id' => $ids['MNM-0001'], 'qty' => 24, 'unit_cost' => 3800],
            ]);

            // Gula Pasir: 5 - 8 = -3. Penjualan demo tidak punya sale sungguhan, jadi pakai adjustment.
            $stock->apply($outlet->id, [
                new StockLine($ids['SBK-0002'], StockMovementType::Adjustment, -8),
            ], note: 'Data demo: terjual sebelum stok dicatat');
        } finally {
            Auth::logout();
        }
    }
}
