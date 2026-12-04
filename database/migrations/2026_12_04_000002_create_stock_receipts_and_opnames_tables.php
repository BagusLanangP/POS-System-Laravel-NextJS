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
        // Goods receipt document. Each line is a 'receive' stock movement
        // with reference ('stock_receipt', id). Append-only.
        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $table->string('supplier_name', 150)->nullable();
            $table->string('document_no', 100)->nullable();
            $table->text('note')->nullable();
            // Sum of qty × unit_cost over all lines, in Rupiah
            $table->bigInteger('total_cost');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            // No updated_at: rows never change
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['outlet_id', 'created_at']);
        });

        // Stock count document. Differences become 'adjustment' stock movements
        // with reference ('stock_opname', id). Append-only.
        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $table->string('reason', 255);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            // No updated_at: rows never change
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['outlet_id', 'created_at']);
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opname_id')->constrained('stock_opnames')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            // Balance at the moment the opname was saved
            $table->integer('system_qty');
            $table->integer('counted_qty');
            // counted_qty - system_qty
            $table->integer('difference');

            $table->unique(['opname_id', 'product_id']);
        });

        DB::statement('ALTER TABLE stock_opname_items ADD CONSTRAINT stock_opname_items_counted_qty_check CHECK (
            counted_qty >= 0
        )');

        // Enforce append-only at the database level
        // OR REPLACE: migrate:fresh drops tables but not functions
        DB::statement('CREATE OR REPLACE FUNCTION stock_documents_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION \'% is append-only: % is not allowed\', TG_TABLE_NAME, TG_OP;
            END;
        $$ LANGUAGE plpgsql');

        foreach (['stock_receipts', 'stock_opnames', 'stock_opname_items'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_no_update_delete
                BEFORE UPDATE OR DELETE ON {$table}
                FOR EACH ROW EXECUTE FUNCTION stock_documents_append_only()");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_receipts');
        DB::statement('DROP FUNCTION IF EXISTS stock_documents_append_only()');
    }
};
