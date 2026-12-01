<?php

namespace App\Http\Requests\Product;

use App\Enums\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => strtoupper(trim($this->input('sku')))]);
        }
    }

    /**
     * SKU boleh ikut dikirim (misalnya form edit mengirim semua field),
     * tetapi ProductService menolaknya kalau nilainya berbeda.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => ['sometimes', 'required', 'string', 'max:50'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'unit' => ['sometimes', 'required', Rule::enum(Unit::class)],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
