<?php

namespace Database\Factories;

use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockBalance>
 */
class StockBalanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'product_id' => Product::factory(),
            'qty' => 0,
            'avg_cost' => 0,
        ];
    }
}
