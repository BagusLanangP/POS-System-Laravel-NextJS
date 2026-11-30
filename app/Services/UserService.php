<?php

namespace App\Services;

use App\DTOs\CreateUserData;
use App\DTOs\UpdateUserData;
use App\Enums\Role;
use App\Exceptions\CannotModifySelfException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Aturan yang tidak dijaga database:
 * - Admin tidak punya gerai. Role lain wajib punya gerai.
 * - Hanya kepala toko dan supervisor yang punya PIN (untuk menyetujui void).
 * - Admin tidak bisa menonaktifkan atau menurunkan role dirinya sendiri.
 * - User yang dinonaktifkan langsung kehilangan semua token-nya.
 */
class UserService
{
    public function __construct(private readonly UserRepositoryInterface $users) {}

    public function paginate(int $perPage, ?int $outletId = null): LengthAwarePaginator
    {
        return $this->users->paginate($perPage, $outletId);
    }

    public function create(CreateUserData $data): User
    {
        $this->assertOutletMatchesRole($data->role, $data->outletId);
        $this->assertPinAllowed($data->role, $data->pin);

        return DB::transaction(function () use ($data): User {
            /** @var User $user */
            $user = $this->users->create([
                'name' => $data->name,
                'username' => $data->username,
                'password' => $data->password,
                'role' => $data->role,
                'outlet_id' => $data->outletId,
                'is_active' => $data->isActive,
            ]);

            if ($data->pin !== null) {
                $user->forceFill(['pin_hash' => Hash::make($data->pin)])->save();
            }

            return $user->load('outlet');
        });
    }

    public function update(User $user, UpdateUserData $data, User $actor): User
    {
        $role = $data->has('role') ? $data->role : $user->role;

        if ($user->is($actor) && ($role !== Role::Admin || $data->isActive === false)) {
            throw new CannotModifySelfException;
        }

        $outletId = match (true) {
            $data->has('outlet_id') => $data->outletId,
            // Dipromosikan jadi admin: gerai lama otomatis dilepas.
            ! $role->requiresOutlet() => null,
            default => $user->outlet_id,
        };

        $this->assertOutletMatchesRole($role, $outletId);
        $this->assertPinAllowed($role, $data->has('pin') ? $data->pin : null);

        $attributes = ['role' => $role, 'outlet_id' => $outletId];
        foreach (['name', 'username', 'password'] as $field) {
            if ($data->has($field) && $data->{$field} !== null) {
                $attributes[$field] = $data->{$field};
            }
        }
        if ($data->has('is_active') && $data->isActive !== null) {
            $attributes['is_active'] = $data->isActive;
        }

        return DB::transaction(function () use ($user, $data, $role, $attributes): User {
            $wasActive = $user->is_active;

            $user->fill($attributes);

            if (! $role->canApproveVoid()) {
                $user->pin_hash = null;
            } elseif ($data->has('pin') && $data->pin !== null) {
                $user->pin_hash = Hash::make($data->pin);
            }

            $user->save();

            if ($wasActive && ! $user->is_active) {
                $this->users->revokeTokens($user);
            }

            return $user->refresh()->load('outlet');
        });
    }

    private function assertOutletMatchesRole(Role $role, ?int $outletId): void
    {
        if ($role->requiresOutlet() && $outletId === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Gerai wajib diisi untuk role ini.',
            ]);
        }

        if (! $role->requiresOutlet() && $outletId !== null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Admin tidak boleh terikat ke gerai.',
            ]);
        }
    }

    private function assertPinAllowed(Role $role, ?string $pin): void
    {
        if ($pin !== null && ! $role->canApproveVoid()) {
            throw ValidationException::withMessages([
                'pin' => 'PIN hanya untuk kepala toko dan supervisor.',
            ]);
        }
    }
}
