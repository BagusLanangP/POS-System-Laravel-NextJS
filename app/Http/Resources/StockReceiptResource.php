<?php

namespace App\Http\Resources;

use App\Models\Outlet;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dokumen penerimaan barang. Modal (total_cost, unit_cost, line_cost) hanya
 * tampil untuk user yang lolos StockPolicy::viewCost. `items` hanya ada kalau
 * relasi `movements` (dengan `product`) dimuat; muat `creator` lebih dulu.
 *
 * @mixin StockReceipt
 */
class StockReceiptResource extends JsonResource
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

        return [
            'id' => $this->id,
            'supplier_name' => $this->supplier_name,
            'document_no' => $this->document_no,
            'note' => $this->note,
            'item_count' => $this->movements_count ?? $this->movements->count(),
            'total_cost' => $this->when($canViewCost, $this->total_cost),
            'created_by' => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'items' => $this->whenLoaded('movements', fn () => $this->movements->map(
                fn (StockMovement $movement): array => [
                    'product_id' => $movement->product_id,
                    'sku' => $movement->product->sku,
                    'name' => $movement->product->name,
                    'qty' => $movement->qty_change,
                    ...($canViewCost ? [
                        'unit_cost' => $movement->unit_cost,
                        'line_cost' => $movement->qty_change * $movement->unit_cost,
                    ] : []),
                ],
            )->values()->all()),
        ];
    }
}
