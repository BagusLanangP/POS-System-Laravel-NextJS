<?php

namespace Database\Factories;

use App\Models\Outlet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Outlet>
 */
class OutletFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('???##')),
            'name' => 'Gerai '.fake()->city(),
            'year_established' => fake()->numberBetween(2000, 2026),
            'phone' => fake()->numerify('0361######'),
            'address' => fake()->address(),
            'description' => null,
            'timezone' => 'Asia/Makassar',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
