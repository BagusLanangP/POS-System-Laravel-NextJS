<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * pin_hash dan login_pin_hash sengaja tidak mass assignable. Diisi lewat UserService.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'login_code',
        'password',
        'role',
        'outlet_id',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'pin_hash',
        'login_pin_hash',
        'remember_token',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Outlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /**
     * Setingkat admin: admin atau owner. Owner mewarisi semua hak admin.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, [Role::Admin, Role::Owner], true);
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    /**
     * Admin boleh mengakses semua gerai. Role lain hanya gerainya sendiri.
     */
    public function canAccessOutlet(int $outletId): bool
    {
        return $this->isAdmin() || $this->outlet_id === $outletId;
    }
}
