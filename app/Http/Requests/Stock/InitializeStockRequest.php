<?php

namespace App\Http\Requests\Stock;

use App\Models\StockBalance;
use Illuminate\Foundation\Http\FormRequest;

class InitializeStockRequest extends FormRequest
{
    public const MAX_ROWS = 500;

    public const MAX_QTY = 1_000_000;

    /**
     * Batas atas modal per unit, untuk menangkap salah ketik (Rp1 miliar).
     */
    public const MAX_UNIT_COST = 1_000_000_000;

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
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QTY],
            // Rupiah bulat per unit; kosong berarti modal belum diketahui (0).
            'items.*.unit_cost' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_UNIT_COST],
        ];
    }

    /**
     * @return array<int, array{qty: int, unit_cost: ?int}> product_id => item
     */
    public function items(): array
    {
        $items = [];
        foreach ($this->validated('items') as $row) {
            $items[(int) $row['product_id']] = [
                'qty' => (int) $row['qty'],
                'unit_cost' => isset($row['unit_cost']) ? (int) $row['unit_cost'] : null,
            ];
        }

        return $items;
    }
}
