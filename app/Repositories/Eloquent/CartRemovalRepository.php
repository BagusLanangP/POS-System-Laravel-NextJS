<?php

namespace App\Repositories\Eloquent;

use App\Enums\CartRemovalKind;
use App\Models\CartRemoval;
use App\Repositories\Contracts\CartRemovalRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CartRemovalRepository implements CartRemovalRepositoryInterface
{
    public function existingBatches(array $batchUuids): array
    {
        if ($batchUuids === []) {
            return [];
        }

        return CartRemoval::query()
            ->whereIn('batch_uuid', $batchUuids)
            ->distinct()
            ->pluck('batch_uuid')
            ->all();
    }

    public function insertIgnoringDuplicates(array $rows): int
    {
        return $rows === [] ? 0 : CartRemoval::query()->insertOrIgnore($rows);
    }

    public function totalsForShift(int $shiftId): array
    {
        $row = $this->aggregate(CartRemoval::query()->where('shift_id', $shiftId))->first();

        return [
            'removal_count' => (int) ($row->removal_count ?? 0),
            'cancel_count' => (int) ($row->cancel_count ?? 0),
            'removal_total' => (int) ($row->removal_total ?? 0),
        ];
    }

    public function totalsByCashier(int $outletId, string $date): Collection
    {
        return $this->aggregate(
            CartRemoval::query()->where('outlet_id', $outletId)->where('business_date', $date),
        )
            ->groupBy('cashier_id')
            ->addSelect('cashier_id')
            ->get()
            ->keyBy('cashier_id');
    }

    public function listForDate(int $outletId, string $date, ?int $cashierId): Collection
    {
        return CartRemoval::query()
            ->with(['product:id,sku,name', 'cashier:id,name,username'])
            ->where('outlet_id', $outletId)
            ->where('business_date', $date)
            ->when($cashierId !== null, fn (Builder $query) => $query->where('cashier_id', $cashierId))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(1000)
            ->get();
    }

    /**
     * removal_count: baris yang dihapus atau dikurangi satu per satu.
     * cancel_count: pembatalan seluruh keranjang (dihitung per batch).
     *
     * @param  Builder<CartRemoval>  $query
     * @return \Illuminate\Database\Query\Builder
     */
    private function aggregate(Builder $query)
    {
        return $query->toBase()
            ->selectRaw('COUNT(*) FILTER (WHERE kind <> ?) AS removal_count', [CartRemovalKind::CartCancelled->value])
            ->selectRaw('COUNT(DISTINCT batch_uuid) AS cancel_count')
            ->selectRaw('COALESCE(SUM(line_value), 0) AS removal_total');
    }
}
