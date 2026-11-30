<?php

namespace App\Http\Requests\Outlet;

use App\DTOs\OutletData;
use App\Models\Outlet;
use Illuminate\Foundation\Http\FormRequest;

class StoreOutletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Outlet::class);
    }

    /**
     * Kode gerai dibuat huruf besar sebelum validasi, supaya "dps01" dan
     * "DPS01" dianggap sama oleh aturan unique.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:10', 'alpha_num', 'unique:outlets,code'],
            'name' => ['required', 'string', 'max:100'],
            'year_established' => ['nullable', 'integer', 'between:1900,'.now()->year],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+()\-\s]+$/'],
            'address' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'timezone' => ['sometimes', 'string', 'max:50', 'timezone:all'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function toData(): OutletData
    {
        return new OutletData(
            code: $this->string('code')->toString(),
            name: $this->string('name')->toString(),
            timezone: $this->input('timezone', 'Asia/Makassar'),
            yearEstablished: $this->filled('year_established') ? $this->integer('year_established') : null,
            phone: $this->input('phone'),
            address: $this->input('address'),
            description: $this->input('description'),
            isActive: $this->boolean('is_active', true),
        );
    }
}
