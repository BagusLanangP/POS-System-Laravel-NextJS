<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `price` hanya muncul kalau query memilih harga suatu gerai
 * (lihat ProductRepository::paginate). Nilainya null kalau belum diisi.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'unit' => $this->unit->value,
            'is_active' => $this->is_active,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'barcodes' => ProductBarcodeResource::collection($this->whenLoaded('barcodes')),
            'price' => $this->when(
                array_key_exists('price', $this->resource->getAttributes()),
                fn (): ?int => $this->resource->getAttribute('price') === null
                    ? null
                    : (int) $this->resource->getAttribute('price'),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
