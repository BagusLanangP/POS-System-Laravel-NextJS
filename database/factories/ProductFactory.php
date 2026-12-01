<?php

namespace Database\Factories;

use App\Enums\Unit;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use App\Models\ProductBarcode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sku' => fake()->unique()->bothify('PRD-#####'),
            'name' => ucfirst(fake()->words(3, true)),
            'category_id' => Category::factory(),
            'unit' => Unit::Pcs,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    /**
     * Tambahkan barcode utama.
     */
    public function withBarcode(?string $barcode = null): static
    {
        return $this->has(
            ProductBarcode::factory()->primary()->state(
                $barcode !== null ? ['barcode' => $barcode] : []
            ),
            'barcodes',
        );
    }

    /**
     * Beri harga di satu gerai.
     */
    public function pricedAt(Outlet $outlet, int $price): static
    {
        return $this->has(
            OutletPrice::factory()->state(['outlet_id' => $outlet->id, 'price' => $price]),
            'prices',
        );
    }
}
