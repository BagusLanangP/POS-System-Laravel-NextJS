<?php

namespace App\Http\Requests\Product;

use App\DTOs\CreateProductData;
use App\Enums\Unit;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Keunikan SKU dan barcode dicek di ProductService, supaya error-nya
 * memakai kode domain SKU_TAKEN dan BARCODE_TAKEN.
 */
class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Product::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => strtoupper(trim($this->input('sku')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:50', 'alpha_dash'],
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'unit' => ['sometimes', Rule::enum(Unit::class)],
            'barcodes' => ['sometimes', 'array', 'max:20'],
            'barcodes.*.barcode' => ['required', 'distinct', ...BarcodeRules::format()],
            'barcodes.*.is_primary' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $primaries = collect($this->input('barcodes', []))
                    ->filter(fn ($barcode): bool => filter_var($barcode['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN))
                    ->count();

                if ($primaries > 1) {
                    $validator->errors()->add('barcodes', 'Hanya satu barcode yang boleh ditandai utama.');
                }
            },
        ];
    }

    public function toData(): CreateProductData
    {
        return new CreateProductData(
            sku: $this->string('sku')->toString(),
            name: trim($this->string('name')->toString()),
            categoryId: $this->integer('category_id'),
            unit: $this->enum('unit', Unit::class) ?? Unit::Pcs,
            barcodes: collect($this->validated('barcodes', []))
                ->map(fn (array $barcode): array => [
                    'barcode' => $barcode['barcode'],
                    'is_primary' => (bool) ($barcode['is_primary'] ?? false),
                ])
                ->values()
                ->all(),
        );
    }
}
