<?php

namespace App\Http\Requests\Shift;

use App\Exceptions\SellingNotAllowedException;
use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;

class OpenShiftRequest extends FormRequest
{
    public const MAX_CASH = 999_999_999_999;

    public function authorize(): bool
    {
        return $this->user()->can('open', Shift::class);
    }

    protected function failedAuthorization(): never
    {
        throw new SellingNotAllowedException;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'opening_cash' => ['required', 'integer', 'min:0', 'max:'.self::MAX_CASH],
        ];
    }

    public function openingCash(): int
    {
        return (int) $this->validated('opening_cash');
    }
}
