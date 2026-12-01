<?php

namespace App\Http\Requests\Product;

use App\DTOs\ProductFilters;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class IndexProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Product::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
            // Hanya admin yang memilih gerai. Role lain otomatis gerainya sendiri,
            // dan gerai lain sudah ditolak EnsureOutletAccess.
            'outlet_id' => ['nullable', 'integer', 'exists:outlets,id'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function toFilters(): ProductFilters
    {
        $user = $this->user();

        return new ProductFilters(
            search: $this->filled('search') ? trim($this->string('search')->toString()) : null,
            categoryId: $this->filled('category_id') ? $this->integer('category_id') : null,
            isActive: $this->filled('is_active') ? $this->boolean('is_active') : null,
            priceOutletId: $user->isAdmin()
                ? ($this->filled('outlet_id') ? $this->integer('outlet_id') : null)
                : $user->outlet_id,
            perPage: $this->integer('per_page', 15),
        );
    }
}
