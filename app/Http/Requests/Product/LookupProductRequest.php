<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Gerai diambil dari token untuk role selain admin (BP-01). Kalau outlet_id
 * ikut dikirim, nilainya harus gerai sendiri (dijaga EnsureOutletAccess).
 * Admin wajib memilih gerai.
 */
class LookupProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Product::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'barcode' => ['required_without:product_id', 'prohibits:product_id', 'string', 'max:50'],
            'product_id' => ['required_without:barcode', 'integer'],
            'outlet_id' => [$this->user()->isAdmin() ? 'required' : 'nullable', 'integer', 'exists:outlets,id'],
        ];
    }

    public function outletId(): int
    {
        return $this->user()->isAdmin()
            ? $this->integer('outlet_id')
            : (int) $this->user()->outlet_id;
    }
}
