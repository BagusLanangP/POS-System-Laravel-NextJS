<?php

namespace App\Http\Requests\OutletPrice;

use App\DTOs\OutletPriceFilters;
use App\Models\OutletPrice;
use Illuminate\Foundation\Http\FormRequest;

class IndexOutletPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', [OutletPrice::class, $this->route('outlet')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'missing' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function toFilters(): OutletPriceFilters
    {
        return new OutletPriceFilters(
            search: $this->filled('search') ? trim($this->string('search')->toString()) : null,
            missingOnly: $this->boolean('missing'),
            perPage: $this->integer('per_page', 15),
        );
    }
}
