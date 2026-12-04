<?php

namespace App\Http\Requests\Shift;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Shift::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ShiftStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function status(): ?ShiftStatus
    {
        return ShiftStatus::tryFrom((string) $this->validated('status'));
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }
}
