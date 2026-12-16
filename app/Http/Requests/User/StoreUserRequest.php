<?php

namespace App\Http\Requests\User;

use App\DTOs\CreateUserData;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validasi bentuk data. Aturan role ↔ gerai ↔ PIN ada di UserService.
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['required', Rule::enum(Role::class)],
            'outlet_id' => ['nullable', 'integer', 'exists:outlets,id'],
            'pin' => ['nullable', 'string', 'digits_between:4,6'],
            'login_code' => ['nullable', 'string', 'regex:/^\d{3,8}$/', 'unique:users,login_code'],
            'login_pin' => ['nullable', 'string', 'digits:6'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function toData(): CreateUserData
    {
        return new CreateUserData(
            name: $this->string('name')->toString(),
            username: $this->string('username')->toString(),
            password: $this->string('password')->toString(),
            role: $this->enum('role', Role::class),
            outletId: $this->filled('outlet_id') ? $this->integer('outlet_id') : null,
            pin: $this->filled('pin') ? $this->string('pin')->toString() : null,
            loginCode: $this->filled('login_code') ? $this->string('login_code')->toString() : null,
            loginPin: $this->filled('login_pin') ? $this->string('login_pin')->toString() : null,
            isActive: $this->boolean('is_active', true),
        );
    }
}
