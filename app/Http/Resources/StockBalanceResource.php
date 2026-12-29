<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\ChecksCostVisibility;
use App\Models\StockBalance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Saldo stok satu produk di satu gerai. Modal (avg_cost, stock_value) hanya
 * tampil untuk user yang lolos StockPolicy::viewCost. Muat relasi `product`
 * lebih dulu supaya tidak N+1; gerai diambil dari parameter route {outlet}.
 *
 * @mixin StockBalance
 */
class StockBalanceResource extends JsonResource
{
    use ChecksCostVisibility;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewCost = $this->canViewCost($request, $this->outlet_id);

        return [
            'product_id' => $this->product_id,
            'sku' => $this->product->sku,
            'name' => $this->product->name,
            'unit' => $this->product->unit->value,
            'qty' => $this->qty,
            'is_negative' => $this->qty < 0,
            ...($this->insight === null ? [] : [
                'status' => $this->insight->status->value,
                'daily_sales' => $this->insight->dailySales,
                'days_left' => $this->insight->daysLeft,
                'min_qty' => $this->insight->minQty,
                'last_counted_at' => $this->insight->lastCountedAt?->toIso8601String(),
                'has_movements' => $this->insight->hasMovements,
            ]),
            'avg_cost' => $this->when($canViewCost, $this->avg_cost),
            'stock_value' => $this->when($canViewCost, fn (): int => max(0, $this->qty) * $this->avg_cost),
        ];
    }
}
