<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Barang yang dikurangi dari keranjang kasir sebelum dibayar: hapus baris,
        // kurangi qty, atau batal seluruh transaksi. Bahan laporan "barang dihapus"
        // per kasir. Append-only seperti audit_logs dan stock_movements.
        Schema::create('cart_removals', function (Blueprint $table) {
            $table->id();
            // Dibuat layar kasir; kiriman ulang dengan UUID yang sama diabaikan.
            $table->uuid('client_uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->enum('kind', ['line_removed', 'qty_reduced', 'cart_cancelled']);
            // Mengelompokkan baris dari satu pembatalan keranjang.
            $table->uuid('batch_uuid')->nullable();
            $table->enum('reason', ['customer_cancelled', 'insufficient_money', 'input_error', 'hold_discarded'])->nullable();
            $table->integer('qty');
            // Harga gerai dan potongan promo per unit saat dicatat, dihitung server.
            $table->bigInteger('unit_price');
            $table->bigInteger('unit_discount')->default(0);
            $table->bigInteger('line_value');
            // Tanggal bisnis gerai saat barang dihapus (zona waktu gerai).
            $table->date('business_date');
            // Waktu kejadian di PC kasir (bisa lebih awal dari created_at kalau sempat offline).
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['outlet_id', 'business_date', 'cashier_id']);
            $table->index('shift_id');
        });

        DB::statement('ALTER TABLE cart_removals ADD CONSTRAINT cart_removals_qty_check CHECK (qty > 0)');
        DB::statement('ALTER TABLE cart_removals ADD CONSTRAINT cart_removals_batch_check CHECK (
            (kind = \'cart_cancelled\') = (batch_uuid IS NOT NULL)
            AND (reason IS NULL OR kind = \'cart_cancelled\')
        )');

        // OR REPLACE: migrate:fresh drops tables but not functions
        DB::statement('CREATE OR REPLACE FUNCTION cart_removals_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION \'cart_removals is append-only: % is not allowed\', TG_OP;
            END;
        $$ LANGUAGE plpgsql');

        DB::statement('CREATE TRIGGER cart_removals_no_update_delete
            BEFORE UPDATE OR DELETE ON cart_removals
            FOR EACH ROW EXECUTE FUNCTION cart_removals_append_only()');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cart_removals');
        DB::statement('DROP FUNCTION IF EXISTS cart_removals_append_only()');
    }
};
