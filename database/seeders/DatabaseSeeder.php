<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Data minimal untuk development: satu gerai, satu user per role, dan
 * master data demo (MasterDataSeeder).
 * Semua password: "password". PIN owner, kepala toko, dan supervisor: "123456".
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $outlet = Outlet::factory()->create([
            'code' => 'DPS01',
            'name' => 'Gerai Denpasar 1',
            'timezone' => 'Asia/Makassar',
        ]);

        User::factory()->role(Role::Owner)->withPin('123456')->create([
            'name' => 'Pemilik',
            'username' => 'owner',
        ]);

        User::factory()->role(Role::Admin)->create([
            'name' => 'Administrator',
            'username' => 'admin',
        ]);

        User::factory()->role(Role::StoreHead, $outlet)->withPin('123456')->create([
            'name' => 'Kepala Toko DPS01',
            'username' => 'kepalatoko',
        ]);

        User::factory()->role(Role::Supervisor, $outlet)->withPin('123456')->create([
            'name' => 'Supervisor DPS01',
            'username' => 'supervisor',
        ]);

        User::factory()->role(Role::Cashier, $outlet)->create([
            'name' => 'Kasir DPS01',
            'username' => 'kasir',
        ]);

        $this->call(MasterDataSeeder::class);
    }
}
