<?php

namespace App\Http\Requests\Sale;

use App\Exceptions\VoidNotAllowedException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Kasir mengajukan void; supervisor/kepala toko menyetujui dengan username + PIN
 * pada request yang sama (doc.md 5.2).
 */
class VoidSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('void', $this->route('sale'));
    }

    protected function failedAuthorization(): never
    {
        throw new VoidNotAllowedException;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'supervisor_username' => ['required', 'string', 'max:50'],
            'supervisor_pin' => ['required', 'string', 'max:20'],
        ];
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }

    public function supervisorUsername(): string
    {
        return $this->string('supervisor_username')->toString();
    }

    public function supervisorPin(): string
    {
        return $this->string('supervisor_pin')->toString();
    }
}
