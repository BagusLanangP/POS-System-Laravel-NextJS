<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Default: kasir di gerai baru.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'password' => static::$password ??= Hash::make('password'),
            'pin_hash' => null,
            'role' => Role::Cashier,
            'outlet_id' => Outlet::factory(),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Atur role. Admin tidak punya gerai. Role lain memakai $outlet,
     * atau gerai baru kalau $outlet tidak diberikan.
     */
    public function role(Role $role, ?Outlet $outlet = null): static
    {
        return $this->state(fn (): array => [
            'role' => $role,
            'outlet_id' => $role->requiresOutlet()
                ? ($outlet?->id ?? Outlet::factory())
                : null,
        ]);
    }

    public function withPin(string $pin): static
    {
        return $this->state(fn (): array => ['pin_hash' => Hash::make($pin)]);
    }

    public function withLoginPin(string $code, string $pin): static
    {
        return $this->state(fn (): array => [
            'login_code' => $code,
            'login_pin_hash' => Hash::make($pin),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
