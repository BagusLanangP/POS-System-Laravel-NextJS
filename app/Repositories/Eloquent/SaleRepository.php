<?php

namespace App\Repositories\Eloquent;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Repositories\Contracts\SaleRepositoryInterface;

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
}
