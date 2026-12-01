<?php

namespace App\Http\Requests\Barcode;

use App\Http\Requests\Product\BarcodeRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreBarcodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('barcode'))) {
            $this->merge(['barcode' => trim($this->input('barcode'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'barcode' => ['required', ...BarcodeRules::format()],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
