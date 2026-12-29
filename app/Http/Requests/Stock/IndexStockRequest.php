<?php

namespace App\Http\Requests\Stock;

use App\DTOs\StockFilters;
use App\Enums\StockSort;
use App\Enums\StockStatus;
use App\Models\StockBalance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Daftar stok gerai: semua role gerai boleh melihat.
 */
class IndexStockRequest extends FormRequest
{
    /** Gabungan status yang perlu dicek (StockStatus::attention). */
    public const ATTENTION = 'attention';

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
            'status' => ['nullable', Rule::in([self::ATTENTION, ...array_column(StockStatus::cases(), 'value')])],
            'sort' => ['nullable', Rule::enum(StockSort::class)],
            'include_inactive' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function toFilters(): StockFilters
    {
        return new StockFilters(
            search: $this->filled('search') ? trim($this->string('search')->toString()) : null,
            categoryId: $this->filled('category_id') ? $this->integer('category_id') : null,
            statuses: match (true) {
                ! $this->filled('status') => [],
                $this->input('status') === self::ATTENTION => StockStatus::attention(),
                default => [StockStatus::from($this->input('status'))],
            },
            sort: $this->enum('sort', StockSort::class) ?? StockSort::Name,
            includeInactive: $this->boolean('include_inactive'),
            perPage: $this->integer('per_page', 15),
        );
    }
}
