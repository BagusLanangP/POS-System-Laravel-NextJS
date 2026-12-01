<?php

namespace Database\Factories;

use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutletPrice>
 */
class OutletPriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'product_id' => Product::factory(),
            'price' => fake()->numberBetween(10, 500) * 100,
        ];
    }
}
