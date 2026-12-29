<?php

namespace App\Http\Requests\Category;

use App\Http\Requests\Stock\InitializeStockRequest;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('category'));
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
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'stock_minimum' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.InitializeStockRequest::MAX_QTY],
        ];
    }
}
