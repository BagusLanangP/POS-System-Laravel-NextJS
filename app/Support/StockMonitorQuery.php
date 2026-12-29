<?php

namespace App\Support;

use App\DTOs\StockFilters;
use App\Enums\StockSort;
use App\Models\Outlet;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Status stok, laju jual, dan opname terakhir per produk di satu gerai.
 * Aturannya di docs/features/stock.md; angkanya di config/stock.php.
 * Dihitung saat diminta, jadi tidak ada proses terjadwal.
 */
final class StockMonitorQuery
{
    /**
     * Satu baris per produk yang cocok dengan pencarian dan kategori (status belum disaring).
     *
     * @return Builder<Product>
     */
    public static function rows(Outlet $outlet, StockFilters $filters): Builder
    {
        $facts = self::facts($outlet, $filters);

        $rated = DB::query()->fromSub($facts, 'f')
            ->select('f.*')
            ->selectRaw(
                'CASE WHEN history_days >= ? AND sold_qty > 0
                      THEN sold_qty::numeric / LEAST(history_days, ?) END AS daily_sales',
                [self::days('min_history_days'), self::days('sales_window_days')],
            );

        $left = DB::query()->fromSub($rated, 'r')
            ->select('r.*')
            ->selectRaw('CASE WHEN stock_qty > 0 THEN stock_qty / daily_sales END AS days_left');

        // Urutan WHEN adalah prioritas status.
        $status = DB::query()->fromSub($left, 'd')
            ->select('d.*')
            ->selectRaw("CASE
                WHEN stock_qty < 0 THEN 'negative'
                WHEN stock_qty = 0 AND (last_sold_on IS NOT NULL OR min_qty IS NOT NULL) THEN 'out'
                WHEN stock_qty = 0 THEN 'empty'
                WHEN min_qty IS NOT NULL AND stock_qty < min_qty THEN 'critical'
                WHEN min_qty IS NULL AND history_days >= ? AND days_left <= ? THEN 'critical'
                WHEN min_qty IS NULL AND COALESCE(history_days, 0) < ? AND stock_qty < category_min THEN 'critical'
                WHEN history_days >= ? AND last_sold_on IS NULL THEN 'idle'
                ELSE 'safe'
            END AS stock_status", [
                self::days('min_history_days'),
                self::days('critical_days'),
                self::days('min_history_days'),
                self::days('idle_days'),
            ]);

        // Alias `products` supaya hasilnya tetap bisa dibaca sebagai model Product.
        return Product::query()->fromSub($status, 'products');
    }

    /**
     * @param  Builder<Product>  $rows
     */
    public static function sort(Builder $rows, StockSort $sort): void
    {
        match ($sort) {
            StockSort::Name => null,
            StockSort::Qty => $rows->orderBy('stock_qty'),
            StockSort::LastCounted => $rows->orderByRaw('last_counted_at ASC NULLS FIRST'),
            StockSort::Urgent => $rows
                ->orderByRaw("CASE stock_status WHEN 'negative' THEN 0 WHEN 'out' THEN 1 WHEN 'critical' THEN 2 ELSE 3 END")
                ->orderByRaw("CASE stock_status
                    WHEN 'negative' THEN stock_qty
                    WHEN 'out' THEN -sold_qty
                    WHEN 'critical' THEN days_left
                END ASC NULLS LAST"),
        };

        $rows->orderBy('name')->orderBy('id');
    }

    /**
     * Data mentah per produk, sebelum aturan status diterapkan.
     *
     * @return Builder<Product>
     */
    private static function facts(Outlet $outlet, StockFilters $filters): Builder
    {
        $today = $outlet->businessDate();
        // Hari ini ikut dihitung, jadi jendela N hari mulai dari N-1 hari lalu.
        $soldFrom = $today->subDays(self::days('sales_window_days') - 1)->toDateString();
        $idleFrom = $today->subDays(self::days('idle_days') - 1)->toDateString();

        $sold = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.outlet_id', $outlet->id)
            ->where('sales.status', 'completed')
            ->where('sales.business_date', '>=', min($soldFrom, $idleFrom))
            ->groupBy('sale_items.product_id')
            ->select('sale_items.product_id')
            ->selectRaw('SUM(sale_items.qty) FILTER (WHERE sales.business_date >= ?) AS sold_qty', [$soldFrom])
            ->selectRaw('MAX(sales.business_date) FILTER (WHERE sales.business_date >= ?) AS last_sold_on', [$idleFrom]);

        $counted = DB::table('stock_opname_items')
            ->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_items.opname_id')
            ->where('stock_opnames.outlet_id', $outlet->id)
            ->groupBy('stock_opname_items.product_id')
            ->select('stock_opname_items.product_id')
            ->selectRaw('MAX(stock_opnames.created_at) AS last_counted_at');

        // LATERAL + LIMIT 1 memakai index (outlet_id, product_id, created_at), tidak membaca seluruh ledger.
        $first = DB::table('stock_movements')
            ->select('created_at AS first_moved_at')
            ->where('outlet_id', $outlet->id)
            ->whereColumn('product_id', 'products.id')
            ->orderBy('created_at')
            ->limit(1);

        return Product::query()
            ->select('products.*')
            ->selectRaw('COALESCE(b.qty, 0) AS stock_qty')
            ->selectRaw('COALESCE(b.avg_cost, 0) AS stock_avg_cost')
            ->selectRaw('m.min_qty, cm.category_min, c.last_counted_at, s.last_sold_on')
            ->selectRaw('COALESCE(s.sold_qty, 0) AS sold_qty')
            ->selectRaw('?::date - (fm.first_moved_at AT TIME ZONE ?)::date AS history_days', [$today->toDateString(), $outlet->timezone])
            ->leftJoin('stock_balances AS b', fn (JoinClause $join) => $join
                ->on('b.product_id', '=', 'products.id')->where('b.outlet_id', $outlet->id))
            ->leftJoin('stock_minimums AS m', fn (JoinClause $join) => $join
                ->on('m.product_id', '=', 'products.id')->where('m.outlet_id', $outlet->id))
            ->leftJoinSub($sold, 's', 's.product_id', '=', 'products.id')
            ->leftJoinSub($counted, 'c', 'c.product_id', '=', 'products.id')
            ->leftJoinSub(self::categoryMinimums(), 'cm', 'cm.id', '=', 'products.category_id')
            ->leftJoinLateral($first, 'fm')
            ->when(! $filters->includeInactive, fn (Builder $query) => $query->where('products.is_active', true))
            ->when($filters->search !== null, fn (Builder $query) => ProductSearch::apply($query, $filters->search))
            ->when($filters->categoryId !== null, fn (Builder $query) => $query->whereRaw(
                'products.category_id IN (
                    WITH RECURSIVE tree AS (
                        SELECT id FROM categories WHERE id = ?
                        UNION
                        SELECT child.id FROM categories child JOIN tree ON child.parent_id = tree.id
                    ) SELECT id FROM tree)',
                [$filters->categoryId],
            ));
    }

    /**
     * Batas tiap kategori; yang kosong mengikuti induk terdekat.
     */
    private static function categoryMinimums(): QueryBuilder
    {
        return DB::query()->fromRaw('(
            WITH RECURSIVE tree AS (
                SELECT id, stock_minimum AS category_min FROM categories WHERE parent_id IS NULL
                UNION ALL
                SELECT child.id, COALESCE(child.stock_minimum, tree.category_min)
                FROM categories child JOIN tree ON child.parent_id = tree.id
            ) SELECT id, category_min FROM tree) AS minimums');
    }

    private static function days(string $key): int
    {
        return (int) config("stock.{$key}");
    }
}
