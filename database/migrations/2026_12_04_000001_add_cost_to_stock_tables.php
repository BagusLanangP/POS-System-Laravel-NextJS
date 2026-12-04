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
        Schema::table('stock_balances', function (Blueprint $table) {
            // Weighted average cost per unit in Rupiah, maintained by StockService
            $table->bigInteger('avg_cost')->default(0)->after('qty');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            // Cost per unit in Rupiah for incoming goods (initial, receive)
            $table->bigInteger('unit_cost')->nullable();
        });

        // Incoming goods must carry a cost; a cost is never negative
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_unit_cost_check CHECK (
            (type NOT IN (\'initial\', \'receive\') OR (unit_cost IS NOT NULL))
            AND (unit_cost IS NULL OR unit_cost >= 0)
        )');

        Schema::table('sale_items', function (Blueprint $table) {
            $table->bigInteger('unit_cost')->default(0)->comment('modal per unit saat terjual (Fase 3)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });

        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_unit_cost_check');

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->dropColumn('avg_cost');
        });
    }
};
