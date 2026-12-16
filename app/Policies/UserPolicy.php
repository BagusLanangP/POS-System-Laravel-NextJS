<?php

namespace App\Policies;

use App\Models\User;

/**
 * Kelola user untuk admin dan owner (Matriks Hak Akses, doc.md bagian 6).
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $model): bool
    {
        // Akun owner hanya boleh diubah owner.
        return $user->isAdmin() && (! $model->isOwner() || $user->isOwner());
    }
}
