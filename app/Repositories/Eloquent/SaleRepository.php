<?php

namespace App\Repositories\Eloquent;

use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Repositories\Contracts\SaleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class SaleRepository implements SaleRepositoryInterface
{
    public function findByClientUuid(string $clientUuid): ?Sale
    {
        return Sale::query()->where('client_uuid', $clientUuid)->first();
    }

    public function create(array $attributes): Sale
    {
        return Sale::query()->create($attributes);
    }

    public function createItems(Sale $sale, array $rows): void
    {
        $sale->items()->createMany($rows);
    }

    public function createPayments(Sale $sale, array $rows): void
    {
        $sale->payments()->createMany($rows);
    }

    public function setItemCosts(Sale $sale, array $costByProduct): void
    {
        foreach ($costByProduct as $productId => $unitCost) {
            SaleItem::query()
                ->where('sale_id', $sale->id)
                ->where('product_id', $productId)
                ->update(['unit_cost' => $unitCost]);
        }
    }

    public function paginate(?int $outletId, ?int $cashierId, ?int $shiftId, int $perPage): LengthAwarePaginator
    {
        return Sale::query()
            ->with(['outlet', 'cashier', 'voidedBy', 'voidApprover'])
            ->when($outletId !== null, fn ($q) => $q->where('outlet_id', $outletId))
            ->when($cashierId !== null, fn ($q) => $q->where('cashier_id', $cashierId))
            ->when($shiftId !== null, fn ($q) => $q->where('shift_id', $shiftId))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function lockById(int $id): Sale
    {
        return Sale::query()->lockForUpdate()->findOrFail($id);
    }

    public function markVoided(Sale $sale, int $voidedBy, int $approvedBy, string $reason): void
    {
        $sale->forceFill([
            'status' => SaleStatus::Voided,
            'voided_at' => now(),
            'voided_by' => $voidedBy,
            'void_approved_by' => $approvedBy,
            'void_reason' => $reason,
        ])->save();
    }
}
