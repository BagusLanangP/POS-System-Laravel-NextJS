<?php

namespace App\Http\Resources;

use App\Models\Outlet;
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
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $outlet = $request->route('outlet');
        if (! $outlet instanceof Outlet || $outlet->id !== $this->outlet_id) {
            $outlet = $this->outlet;
        }

        $canViewCost = (bool) $request->user()?->can('viewCost', [StockBalance::class, $outlet]);

        return [
            'product_id' => $this->product_id,
            'sku' => $this->product->sku,
            'name' => $this->product->name,
            'unit' => $this->product->unit->value,
            'qty' => $this->qty,
            'is_negative' => $this->qty < 0,
            'avg_cost' => $this->when($canViewCost, $this->avg_cost),
            'stock_value' => $this->when($canViewCost, fn (): int => max(0, $this->qty) * $this->avg_cost),
        ];
    }
}
