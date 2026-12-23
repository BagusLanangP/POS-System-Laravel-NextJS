<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->enum('direction', ['in', 'out']);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // Nama unik per arah tanpa membedakan huruf besar/kecil.
        DB::statement('CREATE UNIQUE INDEX cash_categories_direction_name_unique ON cash_categories (direction, lower(name))');

        // Kategori awal diisi di migration (bukan seeder) supaya PC toko ikut mendapatkannya.
        $defaults = [
            'out' => ['Belanja barang', 'Paket', 'Arisan', 'Setoran ke kepala toko', 'Lainnya'],
            'in' => ['Tambah uang receh', 'Lainnya'],
        ];
        foreach ($defaults as $direction => $names) {
            foreach ($names as $name) {
                DB::table('cash_categories')->insert([
                    'name' => $name, 'direction' => $direction, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_categories');
    }
};
