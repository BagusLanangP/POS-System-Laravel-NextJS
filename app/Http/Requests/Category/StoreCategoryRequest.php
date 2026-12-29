<?php

namespace App\Http\Requests\Category;

use App\Http\Requests\Stock\InitializeStockRequest;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Keunikan nama per induk dicek di CategoryService.
 */
class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Category::class);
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
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'stock_minimum' => ['nullable', 'integer', 'min:1', 'max:'.InitializeStockRequest::MAX_QTY],
        ];
    }
}
