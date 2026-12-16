<?php

namespace App\Http\Requests\Auth;

use App\DTOs\PinLoginData;
use Illuminate\Foundation\Http\FormRequest;

class PinLoginRequest extends FormRequest
{
    /**
     * Bentuk kode dan PIN dicek di sini supaya input sampah ditolak sebelum
     * menyentuh database dan tidak menghabiskan jatah percobaan akun.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login_code' => ['required', 'string', 'regex:/^\d{3,8}$/'],
            'pin' => ['required', 'string', 'digits:6'],
            // Nama perangkat untuk token, misalnya "kasir-1". Opsional.
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toData(): PinLoginData
    {
        return new PinLoginData(
            loginCode: $this->string('login_code')->toString(),
            pin: $this->string('pin')->toString(),
            deviceName: $this->filled('device_name') ? $this->string('device_name')->toString() : 'pos',
        );
    }
}
