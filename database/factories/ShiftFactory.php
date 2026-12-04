<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\ShiftStatus;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'cashier_id' => fn (array $attributes) => User::factory()
                ->role(Role::Cashier, Outlet::query()->find($attributes['outlet_id'])),
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => ShiftStatus::Open,
        ];
    }
}
