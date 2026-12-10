<?php

namespace App\Http\Requests\Promo;

use App\Enums\PromoType;
use App\Models\Promo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Batas nilai dan urutan periode dicek di PromoService.
 */
class StorePromoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $outletId = $this->input('outlet_id');

        return $this->user()->can('create', [Promo::class, is_numeric($outletId) ? (int) $outletId : null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'outlet_id' => ['nullable', 'integer', 'exists:outlets,id'],
            'type' => ['required', Rule::enum(PromoType::class)],
            'value' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
        ];
    }

    /**
     * Waktu disimpan dalam UTC, apa pun offset yang dikirim client.
     *
     * @return array<string, mixed>
     */
    public function promo(): array
    {
        $data = $this->validated();

        return [
            'product_id' => (int) $data['product_id'],
            'outlet_id' => isset($data['outlet_id']) ? (int) $data['outlet_id'] : null,
            'type' => $data['type'],
            'value' => (int) $data['value'],
            'starts_at' => CarbonImmutable::parse($data['starts_at'])->utc(),
            'ends_at' => CarbonImmutable::parse($data['ends_at'])->utc(),
        ];
    }
}
