<?php

namespace App\Http\Requests\Barcode;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Satu-satunya perubahan: jadikan barcode ini utama. Melepas status utama
 * dilakukan dengan menjadikan barcode lain utama.
 */
class UpdateBarcodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('barcode'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_primary' => ['required', 'accepted'],
        ];
    }
}
