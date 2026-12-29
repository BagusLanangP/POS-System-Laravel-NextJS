<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('phone', 50)->nullable();
            $table->string('address', 255)->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // Nama unik tanpa membedakan huruf besar/kecil.
        DB::statement('CREATE UNIQUE INDEX suppliers_name_unique ON suppliers (lower(name))');

        // Boleh kosong: penerimaan lama hanya punya supplier_name dan tidak bisa
        // diubah (append-only). supplier_name tetap diisi sebagai salinan nama saat itu.
        Schema::table('stock_receipts', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::dropIfExists('suppliers');
    }
};
