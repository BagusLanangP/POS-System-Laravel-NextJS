<?php

namespace App\Services;

use App\DTOs\CreateUserData;
use App\DTOs\UpdateUserData;
use App\Enums\Role;
use App\Exceptions\CannotModifySelfException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Aturan yang tidak dijaga database:
 * - Admin tidak punya gerai. Role lain wajib punya gerai.
 * - Kepala toko dan supervisor wajib punya PIN (untuk menyetujui void).
 *   Role lain tidak boleh punya PIN.
 * - Admin tidak bisa menonaktifkan atau menurunkan role dirinya sendiri.
 * - User yang dinonaktifkan langsung kehilangan semua token-nya.
 * - Pembuatan dan perubahan user dicatat di audit log (BP-02, BP-12).
 */
class UserService
{
    /**
     * Field yang perubahannya dicatat di audit log user.updated.
     */
    private const AUDITED_FIELDS = ['name', 'username', 'role', 'outlet_id', 'is_active'];

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly AuditService $audit,
    ) {}

    public function paginate(int $perPage, ?int $outletId = null): LengthAwarePaginator
    {
        return $this->users->paginate($perPage, $outletId);
    }

    public function create(CreateUserData $data, User $actor): User
    {
        $this->assertMayAssignRole($actor, $data->role);
        $this->assertOutletMatchesRole($data->role, $data->outletId);
        $this->assertPinMatchesRole($data->role, $data->pin, hasExistingPin: false);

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

            $this->audit->record('user.created', $user, $this->auditedValues($user));

            return $user->load('outlet');
        });
    }

    public function update(User $user, UpdateUserData $data, User $actor): User
    {
        $role = $data->has('role') ? $data->role : $user->role;

        if ($user->is($actor) && ($role->requiresOutlet() || $data->isActive === false)) {
            throw new CannotModifySelfException;
        }

        $this->assertMayAssignRole($actor, $role);

        $outletId = match (true) {
            $data->has('outlet_id') => $data->outletId,
            // Dipromosikan jadi admin: gerai lama otomatis dilepas.
            ! $role->requiresOutlet() => null,
            default => $user->outlet_id,
        };

        $this->assertOutletMatchesRole($role, $outletId);
        $this->assertPinMatchesRole(
            $role,
            $data->has('pin') ? $data->pin : null,
            hasExistingPin: $user->pin_hash !== null,
        );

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
            $pinReset = false;

            $user->fill($attributes);

            if (! $role->requiresPin()) {
                $user->pin_hash = null;
            } elseif ($data->has('pin') && $data->pin !== null) {
                $user->pin_hash = Hash::make($data->pin);
                $pinReset = true;
            }

            $this->recordUpdate($user);
            $user->save();

            if ($pinReset) {
                $this->audit->record('user.pin_reset', $user);
            }

            if ($wasActive && ! $user->is_active) {
                $this->users->revokeTokens($user);
            }

            return $user->refresh()->load('outlet');
        });
    }

    /**
     * Hanya owner yang boleh memberikan role owner (mencegah admin
     * menaikkan dirinya atau orang lain).
     */
    private function assertMayAssignRole(User $actor, Role $role): void
    {
        if ($role === Role::Owner && ! $actor->isOwner()) {
            throw new AuthorizationException('Hanya owner yang boleh memberikan role owner.');
        }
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
                'outlet_id' => 'Admin dan owner tidak boleh terikat ke gerai.',
            ]);
        }
    }

    private function assertPinMatchesRole(Role $role, ?string $pin, bool $hasExistingPin): void
    {
        if ($pin !== null && ! $role->requiresPin()) {
            throw ValidationException::withMessages([
                'pin' => 'PIN hanya untuk owner, kepala toko, dan supervisor.',
            ]);
        }

        if ($pin === null && ! $hasExistingPin && $role->requiresPin()) {
            throw ValidationException::withMessages([
                'pin' => 'PIN wajib diisi untuk owner, kepala toko, dan supervisor.',
            ]);
        }
    }

    /**
     * Catat user.updated berisi nilai lama dan baru dari field yang berubah.
     * Dipanggil sebelum save(), selagi nilai lama masih ada di getOriginal().
     */
    private function recordUpdate(User $user): void
    {
        $changed = array_values(array_intersect(self::AUDITED_FIELDS, array_keys($user->getDirty())));
        $passwordChanged = $user->isDirty('password');

        if ($changed === [] && ! $passwordChanged) {
            return;
        }

        $payload = [
            'old' => $this->auditedValues($user, $changed, original: true),
            'new' => $this->auditedValues($user, $changed),
        ];

        // Hanya penandanya. Hash password tidak pernah masuk audit.
        if ($passwordChanged) {
            $payload['password_changed'] = true;
        }

        $this->audit->record('user.updated', $user, $payload);
    }

    /**
     * @param  list<string>|null  $fields
     * @return array<string, mixed>
     */
    private function auditedValues(User $user, ?array $fields = null, bool $original = false): array
    {
        $values = [];

        foreach ($fields ?? self::AUDITED_FIELDS as $field) {
            $value = $original ? $user->getOriginal($field) : $user->getAttribute($field);
            $values[$field] = $value instanceof Role ? $value->value : $value;
        }

        return $values;
    }
}
