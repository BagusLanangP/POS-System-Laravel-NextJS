<?php

namespace App\Http\Resources;

use App\DTOs\SellableProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk respons lookup dikunci sejak Fase 2. `promo` selalu null sampai
 * Fase 4, lalu berisi { id, type, value, discount_amount, final_price }.
 *
 * @property SellableProduct $resource
 */
class LookupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->resource->product;

        return [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'unit' => $product->unit->value,
            'barcode' => $this->resource->barcode,
            'outlet_id' => $this->resource->outletId,
            'price' => $this->resource->price,
            'stock' => $this->resource->stock,
            'promo' => null,
        ];
    }
}
