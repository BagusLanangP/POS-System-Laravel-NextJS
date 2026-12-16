<?php

namespace App\Http\Requests\User;

use App\DTOs\UpdateUserData;
use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('user'));
    }

    /**
     * Update parsial: semua field opsional. Password dan PIN hanya diubah
     * kalau dikirim.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'username' => [
                'sometimes', 'required', 'string', 'max:50', 'alpha_dash',
                Rule::unique('users', 'username')->ignore($this->route('user')),
            ],
            'password' => ['sometimes', 'required', 'string', Password::min(8)],
            'role' => ['sometimes', 'required', Rule::enum(Role::class)],
            'outlet_id' => ['sometimes', 'nullable', 'integer', 'exists:outlets,id'],
            'pin' => ['sometimes', 'nullable', 'string', 'digits_between:4,6'],
            // login_code null = cabut login PIN. login_pin hanya untuk mengisi atau mengganti.
            'login_code' => [
                'sometimes', 'nullable', 'string', 'regex:/^\d{3,8}$/',
                Rule::unique('users', 'login_code')->ignore($this->route('user')),
            ],
            'login_pin' => ['sometimes', 'nullable', 'string', 'digits:6'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    public function toData(): UpdateUserData
    {
        $validated = $this->validated();

        return new UpdateUserData(
            provided: array_keys($validated),
            name: $validated['name'] ?? null,
            username: $validated['username'] ?? null,
            password: $validated['password'] ?? null,
            role: isset($validated['role']) ? Role::from($validated['role']) : null,
            outletId: isset($validated['outlet_id']) ? (int) $validated['outlet_id'] : null,
            pin: $validated['pin'] ?? null,
            loginCode: $validated['login_code'] ?? null,
            loginPin: $validated['login_pin'] ?? null,
            isActive: isset($validated['is_active']) ? (bool) $validated['is_active'] : null,
        );
    }
}
