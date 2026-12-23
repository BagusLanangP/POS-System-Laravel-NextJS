<?php

namespace App\Http\Requests\Cash;

use App\Http\Requests\Shift\OpenShiftRequest;
use App\Models\CashCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Hanya kasir pemilik shift yang mencatat kas.
 */
class StoreCashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('shift')->cashier_id === $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'category_id' => ['required', 'integer', Rule::exists('cash_categories', 'id')->where('is_active', true)],
            'amount' => ['required', 'integer', 'min:1', 'max:'.OpenShiftRequest::MAX_CASH],
            'note' => ['required', 'string', 'max:255'],
        ];
    }

    public function category(): CashCategory
    {
        return CashCategory::query()->findOrFail((int) $this->validated('category_id'));
    }
}
