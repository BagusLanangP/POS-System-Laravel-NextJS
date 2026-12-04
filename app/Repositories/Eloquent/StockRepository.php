<?php

namespace App\Repositories\Eloquent;

use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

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
}
