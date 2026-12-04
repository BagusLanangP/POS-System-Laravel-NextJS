<?php

namespace App\Http\Requests\Sale;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

class IndexSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Sale::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shift_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function shiftId(): ?int
    {
        $id = $this->validated('shift_id');

        return $id === null ? null : (int) $id;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }
}
