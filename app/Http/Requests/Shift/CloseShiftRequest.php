<?php

namespace App\Http\Requests\Shift;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;

class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', $this->shift());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Menutup shift orang lain wajib memberi alasan.
        $closingOwnShift = $this->shift()->cashier_id === $this->user()->id;

        return [
            'counted_cash' => ['required', 'integer', 'min:0', 'max:'.OpenShiftRequest::MAX_CASH],
            'closing_note' => [$closingOwnShift ? 'nullable' : 'required', 'string', 'max:1000'],
        ];
    }

    public function shift(): Shift
    {
        return $this->route('shift');
    }

    public function countedCash(): int
    {
        return (int) $this->validated('counted_cash');
    }

    public function closingNote(): ?string
    {
        return $this->validated('closing_note');
    }
}
