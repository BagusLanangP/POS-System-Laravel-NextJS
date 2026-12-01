<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Satu produk beserta harganya di satu gerai. Resource-nya adalah Product
 * yang di-join dengan outlet_prices (atribut `price` dan `price_updated_at`).
 *
 * @mixin Product
 */
class OutletPriceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $price = $this->resource->getAttribute('price');
        $updatedAt = $this->resource->getAttribute('price_updated_at');

        return [
            'product_id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'unit' => $this->unit->value,
            'is_active' => $this->is_active,
            'price' => $price === null ? null : (int) $price,
            'price_updated_at' => $updatedAt === null ? null : Carbon::parse($updatedAt)->toIso8601String(),
        ];
    }
}
