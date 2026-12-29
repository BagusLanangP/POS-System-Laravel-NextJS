<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Batas stok per produk per gerai, pengganti hitungan otomatis. Dipisah dari
        // stock_balances karena tabel itu ringkasan yang bisa dibangun ulang dari ledger.
        Schema::create('stock_minimums', function (Blueprint $table) {
            $table->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->integer('min_qty');
            $table->timestampsTz();

            $table->primary(['outlet_id', 'product_id']);
        });
        DB::statement('ALTER TABLE stock_minimums ADD CONSTRAINT stock_minimums_min_qty_check CHECK (min_qty > 0)');

        // Batas sementara selama produk belum punya cukup riwayat penjualan.
        Schema::table('categories', function (Blueprint $table) {
            $table->integer('stock_minimum')->nullable();
        });
        DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_stock_minimum_check CHECK (stock_minimum > 0)');

        // Mencari opname terakhir per produk.
        Schema::table('stock_opname_items', function (Blueprint $table) {
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::table('stock_opname_items', function (Blueprint $table) {
            $table->dropIndex(['product_id']);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('stock_minimum');
        });
        Schema::dropIfExists('stock_minimums');
    }
};
