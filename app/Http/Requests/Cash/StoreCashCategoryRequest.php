<?php

namespace App\Http\Requests\Cash;

use App\Enums\CashDirection;
use App\Models\CashCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCashCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', CashCategory::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'direction' => ['required', Rule::enum(CashDirection::class)],
        ];
    }
}
