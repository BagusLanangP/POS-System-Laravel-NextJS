<?php

namespace App\Http\Resources;

use App\Models\Outlet;
use App\Models\StockBalance;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dokumen stock opname. Nilai selisih (unit_cost, value_difference,
 * total_value_difference) hanya tampil untuk user yang lolos
 * StockPolicy::viewCost. `items` hanya ada kalau dimuat lewat
 * StockOpnameService::loadDetail (yang mengisi unit_cost per baris);
 * muat `creator` lebih dulu.
 *
 * @mixin StockOpname
 */
class StockOpnameResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $outlet = $request->route('outlet');
        if (! $outlet instanceof Outlet || $outlet->id !== $this->outlet_id) {
            $outlet = Outlet::query()->findOrFail($this->outlet_id);
        }

        $canViewCost = (bool) $request->user()?->can('viewCost', [StockBalance::class, $outlet]);
        $itemsLoaded = $this->relationLoaded('items');

        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'item_count' => $this->items_count ?? $this->items->count(),
            'total_value_difference' => $this->when(
                $canViewCost && $itemsLoaded,
                fn (): int => (int) $this->items->sum(
                    fn (StockOpnameItem $item): int => $item->difference * (int) $item->getAttribute('unit_cost'),
                ),
            ),
            'created_by' => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(
                fn (StockOpnameItem $item): array => [
                    'product_id' => $item->product_id,
                    'sku' => $item->product->sku,
                    'name' => $item->product->name,
                    'system_qty' => $item->system_qty,
                    'counted_qty' => $item->counted_qty,
                    'difference' => $item->difference,
                    'status' => match (true) {
                        $item->difference === 0 => 'match',
                        $item->difference > 0 => 'over',
                        default => 'short',
                    },
                    ...($canViewCost ? [
                        'unit_cost' => (int) $item->getAttribute('unit_cost'),
                        'value_difference' => $item->difference * (int) $item->getAttribute('unit_cost'),
                    ] : []),
                ],
            )->values()->all()),
        ];
    }
}
