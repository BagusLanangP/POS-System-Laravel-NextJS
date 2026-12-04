<?php

namespace App\Http\Requests\Stock;

use App\Models\StockBalance;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Daftar dan detail dokumen stok gerai (penerimaan barang, stock opname).
 */
class IndexStockDocumentRequest extends FormRequest
{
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
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function perPage(): int
    {
        return $this->integer('per_page', 15);
    }
}
