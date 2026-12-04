<?php

namespace App\Http\Requests\Stock;

use App\DTOs\StockFilters;
use App\Models\StockBalance;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Daftar stok gerai: semua role gerai boleh melihat.
 */
class IndexStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', [StockBalance::class, $this->route('outlet')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'negative' => ['nullable', 'boolean'],
            'include_inactive' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function toFilters(): StockFilters
    {
        return new StockFilters(
            search: $this->filled('search') ? trim($this->string('search')->toString()) : null,
            categoryId: $this->filled('category_id') ? $this->integer('category_id') : null,
            negativeOnly: $this->boolean('negative'),
            includeInactive: $this->boolean('include_inactive'),
            perPage: $this->integer('per_page', 15),
        );
    }
}
