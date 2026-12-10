<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Promo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: promo 10% semua gerai yang sedang berjalan.
 *
 * @extends Factory<Promo>
 */
class PromoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'outlet_id' => null,
            'type' => 'percent',
            'value' => 10,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ];
    }
}
