<?php

namespace App\Http\Requests\Report;

use App\Enums\Role;
use App\Models\Outlet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DailyReportRequest extends FormRequest
{
    /**
     * Laporan untuk admin, kepala toko, dan supervisor. Isolasi gerai dijaga
     * middleware outlet.access.
     */
    public function authorize(): bool
    {
        return $this->user()->role !== Role::Cashier;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'outlet_id' => [Rule::requiredIf($this->user()->isAdmin()), 'nullable', 'integer', 'exists:outlets,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'outlet_id.required' => 'Gerai wajib dipilih.',
        ];
    }

    public function outlet(): Outlet
    {
        return Outlet::query()->findOrFail($this->validated('outlet_id') ?? $this->user()->outlet_id);
    }

    public function reportDate(): ?string
    {
        return $this->validated('date');
    }
}
