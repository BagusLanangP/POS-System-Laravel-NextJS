<?php

namespace App\Http\Requests\Stock;

use App\Models\StockBalance;
use Illuminate\Foundation\Http\FormRequest;

class StoreStockOpnameRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:'.InitializeStockRequest::MAX_ROWS],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            // 0 sah: barang habis / hilang semua.
            'items.*.counted_qty' => ['required', 'integer', 'min:0', 'max:'.InitializeStockRequest::MAX_QTY],
        ];
    }

    public function reason(): string
    {
        return $this->validated('reason');
    }

    /**
     * @return array<int, int> product_id => counted_qty, urut input
     */
    public function counted(): array
    {
        $counted = [];
        foreach ($this->validated('items') as $row) {
            $counted[(int) $row['product_id']] = (int) $row['counted_qty'];
        }

        return $counted;
    }
}
