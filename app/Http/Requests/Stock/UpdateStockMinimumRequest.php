<?php

namespace App\Http\Requests\Stock;

use App\Models\StockBalance;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStockMinimumRequest extends FormRequest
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
            'min_qty' => ['required', 'integer', 'min:1', 'max:'.InitializeStockRequest::MAX_QTY],
        ];
    }
}
