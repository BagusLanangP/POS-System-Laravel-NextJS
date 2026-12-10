<?php

namespace App\Http\Resources;

use App\DTOs\SellableProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk respons lookup dikunci sejak Fase 2. `promo` null kalau tidak ada
 * diskon; discount_amount dan final_price dihitung per unit.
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
        $promo = $this->resource->promo;

        return [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'unit' => $product->unit->value,
            'barcode' => $this->resource->barcode,
            'outlet_id' => $this->resource->outletId,
            'price' => $this->resource->price,
            'stock' => $this->resource->stock,
            'promo' => $promo === null ? null : [
                'id' => $promo->id,
                'type' => $promo->type->value,
                'value' => $promo->value,
                'discount_amount' => $this->resource->discount,
                'final_price' => $this->resource->price - $this->resource->discount,
            ],
        ];
    }
}
