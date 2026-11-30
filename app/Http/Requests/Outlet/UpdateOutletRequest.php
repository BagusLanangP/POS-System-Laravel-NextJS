<?php

namespace App\Http\Requests\Outlet;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOutletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('outlet'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /**
     * Update parsial: semua field opsional.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'sometimes', 'required', 'string', 'max:10', 'alpha_num',
                Rule::unique('outlets', 'code')->ignore($this->route('outlet')),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'year_established' => ['sometimes', 'nullable', 'integer', 'between:1900,'.now()->year],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[0-9+()\-\s]+$/'],
            'address' => ['sometimes', 'nullable', 'string'],
            'description' => ['sometimes', 'nullable', 'string'],
            'timezone' => ['sometimes', 'required', 'string', 'max:50', 'timezone:all'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
