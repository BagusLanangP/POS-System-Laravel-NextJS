<?php

namespace App\Http\Requests\Stock;

use App\Models\StockBalance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', [StockBalance::class, $this->route('outlet')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            // Dulu teks bebas. Ditolak, bukan diabaikan, supaya layar versi lama tidak kehilangan isian diam-diam.
            'supplier_name' => ['prohibited'],
            'document_no' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:'.InitializeStockRequest::MAX_ROWS],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:'.InitializeStockRequest::MAX_QTY],
            // Rupiah bulat per unit; 0 untuk barang gratis (bonus).
            'items.*.unit_cost' => ['required', 'integer', 'min:0', 'max:'.InitializeStockRequest::MAX_UNIT_COST],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.exists' => 'Supplier tidak ditemukan atau sudah nonaktif.',
            'supplier_name.prohibited' => 'Supplier sekarang dipilih dari daftar. Muat ulang halaman.',
        ];
    }

    /**
     * @return array{supplier_id: ?int, document_no: ?string, note: ?string}
     */
    public function receiptHeader(): array
    {
        return [
            'supplier_id' => $this->filled('supplier_id') ? $this->integer('supplier_id') : null,
            'document_no' => $this->validated('document_no'),
            'note' => $this->validated('note'),
        ];
    }

    /**
     * @return list<array{product_id: int, qty: int, unit_cost: int}>
     */
    public function items(): array
    {
        return array_map(fn (array $row): array => [
            'product_id' => (int) $row['product_id'],
            'qty' => (int) $row['qty'],
            'unit_cost' => (int) $row['unit_cost'],
        ], array_values($this->validated('items')));
    }
}
