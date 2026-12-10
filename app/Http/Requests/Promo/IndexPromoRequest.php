<?php

namespace App\Http\Requests\Promo;

use App\Models\Promo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPromoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Promo::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'outlet_id' => ['nullable', 'integer', 'exists:outlets,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['running', 'upcoming', 'ended', 'inactive'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
