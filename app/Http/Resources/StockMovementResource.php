<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\ChecksCostVisibility;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris riwayat mutasi stok. unit_cost hanya tampil untuk user yang lolos
 * StockPolicy::viewCost. Muat relasi `product` dan `creator` lebih dulu.
 *
 * @mixin StockMovement
 */
class StockMovementResource extends JsonResource
{
    use ChecksCostVisibility;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => [
                'id' => $this->product->id,
                'sku' => $this->product->sku,
                'name' => $this->product->name,
            ],
            'type' => $this->type->value,
            'qty_change' => $this->qty_change,
            'unit_cost' => $this->when($this->canViewCost($request, $this->outlet_id), $this->unit_cost),
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'note' => $this->note,
            'created_by' => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
