<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Password, pin_hash, dan login_pin_hash tidak pernah dikirim. FE cukup tahu
 * has_pin dan has_login_pin. login_code adalah ID, bukan rahasia.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'role' => $this->role->value,
            'outlet_id' => $this->outlet_id,
            'outlet' => $this->outlet ? new OutletResource($this->outlet) : null,
            'has_pin' => $this->pin_hash !== null,
            'login_code' => $this->login_code,
            'has_login_pin' => $this->login_pin_hash !== null,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
