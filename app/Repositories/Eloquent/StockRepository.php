<?php

namespace App\Repositories\Eloquent;

use App\DTOs\StockFilters;
use App\DTOs\StockInsight;
use App\DTOs\StockMovementFilters;
use App\Enums\StockStatus;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Support\StockMonitorQuery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

class StockRepository implements StockRepositoryInterface
{
    public function lockBalances(int $outletId, array $productIds): array
    {
        $productIds = array_values(array_unique($productIds));
        sort($productIds);

        if ($productIds === []) {
            return [];
        }

        // INSERT … ON CONFLICT DO NOTHING: baris yang sudah ada tidak disentuh.
        StockBalance::query()->insertOrIgnore(array_map(
            fn (int $productId): array => ['outlet_id' => $outletId, 'product_id' => $productId],
            $productIds,
        ));

        return StockBalance::query()
            ->where('outlet_id', $outletId)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id')
            ->all();
    }

    public function productIdsWithMovements(int $outletId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return StockMovement::query()
            ->where('outlet_id', $outletId)
            ->whereIn('product_id', $productIds)
            ->distinct()
            ->orderBy('product_id')
            ->pluck('product_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function createMovement(array $attributes): void
    {
        StockMovement::query()->create($attributes);
    }

    public function saveBalance(StockBalance $balance): void
    {
        $balance->save();
    }

    public function balancesWithProduct(int $outletId, array $productIds): Collection
    {
        return StockBalance::query()
            ->with('product')
            ->where('outlet_id', $outletId)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->get();
    }

    public function stockStatusCounts(Outlet $outlet, StockFilters $filters): array
    {
        $counts = StockMonitorQuery::rows($outlet, $filters)
            ->toBase()
            ->select('stock_status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('stock_status')
            ->pluck('total', 'stock_status');

        $result = [];
        foreach (StockStatus::cases() as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result;
    }

    public function paginateBalances(Outlet $outlet, StockFilters $filters, int $total): LengthAwarePaginator
    {
        $rows = StockMonitorQuery::rows($outlet, $filters)
            ->when($filters->statuses !== [], fn (Builder $query) => $query->whereIn(
                'stock_status',
                array_map(fn (StockStatus $status): string => $status->value, $filters->statuses),
            ));
        StockMonitorQuery::sort($rows, $filters->sort);

        return $rows->paginate($filters->perPage, total: $total)->through(function (Product $product) use ($outlet): StockBalance {
            $balance = new StockBalance([
                'outlet_id' => $outlet->id,
                'product_id' => $product->id,
                'qty' => (int) $product->getAttribute('stock_qty'),
                'avg_cost' => (int) $product->getAttribute('stock_avg_cost'),
            ]);

            $float = fn (string $key): ?float => $product->getAttribute($key) === null
                ? null
                : round((float) $product->getAttribute($key), 2);
            $minQty = $product->getAttribute('min_qty');
            $lastCounted = $product->getAttribute('last_counted_at');

            $balance->insight = new StockInsight(
                status: StockStatus::from($product->getAttribute('stock_status')),
                dailySales: $float('daily_sales'),
                daysLeft: $float('days_left'),
                minQty: $minQty === null ? null : (int) $minQty,
                lastCountedAt: $lastCounted === null ? null : CarbonImmutable::parse($lastCounted)->utc(),
                hasMovements: $product->getAttribute('history_days') !== null,
            );

            return $balance->setRelation('product', $product);
        });
    }

    public function minimum(int $outletId, int $productId): ?int
    {
        $value = DB::table('stock_minimums')
            ->where('outlet_id', $outletId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->value('min_qty');

        return $value === null ? null : (int) $value;
    }

    public function saveMinimum(int $outletId, int $productId, ?int $minQty): void
    {
        $key = ['outlet_id' => $outletId, 'product_id' => $productId];

        if ($minQty === null) {
            DB::table('stock_minimums')->where($key)->delete();

            return;
        }

        DB::table('stock_minimums')->upsert(
            [[...$key, 'min_qty' => $minQty, 'created_at' => now(), 'updated_at' => now()]],
            ['outlet_id', 'product_id'],
            ['min_qty', 'updated_at'],
        );
    }

    public function totalStockValue(int $outletId): int
    {
        return (int) DB::table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.outlet_id', $outletId)
            ->where('products.is_active', true)
            ->sum(DB::raw('GREATEST(stock_balances.qty, 0)::bigint * stock_balances.avg_cost'));
    }

    public function paginateMovements(int $outletId, StockMovementFilters $filters): LengthAwarePaginator
    {
        // created_at bertipe timestamptz: kirim batas dengan offset eksplisit
        // supaya tidak bergantung pada zona waktu sesi database.
        return StockMovement::query()
            ->with(['product', 'creator'])
            ->where('outlet_id', $outletId)
            ->when($filters->productId !== null, fn (Builder $query) => $query->where('product_id', $filters->productId))
            ->when($filters->type !== null, fn (Builder $query) => $query->where('type', $filters->type->value))
            ->when($filters->from !== null, fn (Builder $query) => $query->where('created_at', '>=', $filters->from->utc()->format('Y-m-d H:i:s.uP')))
            ->when($filters->to !== null, fn (Builder $query) => $query->where('created_at', '<=', $filters->to->utc()->format('Y-m-d H:i:s.uP')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters->perPage);
    }

    public function ledgerMismatches(?int $outletId): BaseCollection
    {
        $ledger = DB::table('stock_movements')
            ->select('outlet_id', 'product_id')
            ->selectRaw('SUM(qty_change) AS ledger_qty')
            ->when($outletId !== null, fn ($query) => $query->where('outlet_id', $outletId))
            ->groupBy('outlet_id', 'product_id');

        // FULL JOIN: ledger tanpa saldo dan saldo tanpa ledger ikut terbaca.
        return DB::table('stock_balances AS b')
            ->joinSub($ledger, 'l', fn (JoinClause $join) => $join
                ->on('l.outlet_id', '=', 'b.outlet_id')
                ->on('l.product_id', '=', 'b.product_id'), type: 'full')
            ->join('outlets AS o', 'o.id', '=', DB::raw('COALESCE(b.outlet_id, l.outlet_id)'))
            ->join('products AS p', 'p.id', '=', DB::raw('COALESCE(b.product_id, l.product_id)'))
            ->select('o.id AS outlet_id', 'p.id AS product_id', 'o.code AS outlet_code', 'p.sku')
            ->selectRaw('COALESCE(b.qty, 0) AS balance_qty')
            ->selectRaw('COALESCE(l.ledger_qty, 0) AS ledger_qty')
            ->whereRaw('COALESCE(b.qty, 0) <> COALESCE(l.ledger_qty, 0)')
            ->when($outletId !== null, fn ($query) => $query->where('o.id', $outletId))
            ->orderBy('o.id')
            ->orderBy('p.id')
            ->get()
            ->map(function (object $row): object {
                $row->outlet_id = (int) $row->outlet_id;
                $row->product_id = (int) $row->product_id;
                $row->balance_qty = (int) $row->balance_qty;
                $row->ledger_qty = (int) $row->ledger_qty;

                return $row;
            });
    }
}
