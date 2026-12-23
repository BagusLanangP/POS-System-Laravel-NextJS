<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kas masuk/keluar di luar penjualan. Tidak bisa dihapus; salah input
        // dibatalkan (cancelled_at), jejaknya tetap ada.
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            // Dibuat layar kasir; kiriman ulang dengan UUID yang sama tidak dicatat dua kali.
            $table->uuid('client_uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('cash_categories')->restrictOnDelete();
            $table->enum('direction', ['in', 'out']);
            $table->bigInteger('amount');
            $table->string('note', 255);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();

            $table->index('shift_id');
            $table->index(['outlet_id', 'cashier_id']);
        });

        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_cancel_check CHECK (
            (cancelled_at IS NULL) = (cancel_reason IS NULL)
        )');

        // Satu-satunya perubahan yang boleh: membatalkan catatan yang belum dibatalkan.
        // OR REPLACE: migrate:fresh drops tables but not functions
        DB::statement('CREATE OR REPLACE FUNCTION cash_movements_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = \'UPDATE\' AND OLD.cancelled_at IS NULL AND NEW.cancelled_at IS NOT NULL
                    AND (to_jsonb(NEW) - \'cancelled_at\' - \'cancel_reason\') = (to_jsonb(OLD) - \'cancelled_at\' - \'cancel_reason\') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION \'cash_movements: % is not allowed\', TG_OP;
            END;
        $$ LANGUAGE plpgsql');

        DB::statement('CREATE TRIGGER cash_movements_no_update_delete
            BEFORE UPDATE OR DELETE ON cash_movements
            FOR EACH ROW EXECUTE FUNCTION cash_movements_guard()');
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        DB::statement('DROP FUNCTION IF EXISTS cash_movements_guard()');
    }
};
