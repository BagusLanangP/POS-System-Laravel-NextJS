<?php

namespace App\Http\Requests\Auth;

use App\DTOs\LoginData;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
            // Nama perangkat untuk token, misalnya "kasir-1". Opsional.
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toData(): LoginData
    {
        return new LoginData(
            username: $this->string('username')->toString(),
            password: $this->string('password')->toString(),
            deviceName: $this->filled('device_name') ? $this->string('device_name')->toString() : 'pos',
        );
    }
}
