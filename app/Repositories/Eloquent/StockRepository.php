<?php

namespace App\Repositories\Eloquent;

use App\DTOs\StockFilters;
use App\DTOs\StockMovementFilters;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Support\ProductSearch;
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

    public function paginateBalances(int $outletId, StockFilters $filters): LengthAwarePaginator
    {
        $paginator = Product::query()
            ->select('products.*')
            ->selectRaw('COALESCE(stock_balances.qty, 0) AS stock_qty')
            ->selectRaw('COALESCE(stock_balances.avg_cost, 0) AS stock_avg_cost')
            ->leftJoin('stock_balances', fn (JoinClause $join) => $join
                ->on('stock_balances.product_id', '=', 'products.id')
                ->where('stock_balances.outlet_id', $outletId))
            ->when(! $filters->includeInactive, fn (Builder $query) => $query->where('products.is_active', true))
            ->when($filters->search !== null, fn (Builder $query) => ProductSearch::apply($query, $filters->search))
            ->when($filters->categoryId !== null, fn (Builder $query) => $query->where('products.category_id', $filters->categoryId))
            ->when($filters->negativeOnly, fn (Builder $query) => $query->where('stock_balances.qty', '<', 0))
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->paginate($filters->perPage);

        return $paginator->through(function (Product $product) use ($outletId): StockBalance {
            $balance = new StockBalance([
                'outlet_id' => $outletId,
                'product_id' => $product->id,
                'qty' => (int) $product->getAttribute('stock_qty'),
                'avg_cost' => (int) $product->getAttribute('stock_avg_cost'),
            ]);

            return $balance->setRelation('product', $product);
        });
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
