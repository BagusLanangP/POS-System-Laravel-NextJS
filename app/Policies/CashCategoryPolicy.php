<?php

namespace App\Policies;

use App\Models\CashCategory;
use App\Models\User;

/**
 * Semua role boleh melihat (kasir memilihnya). Hanya admin yang mengubah.
 */
class CashCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, CashCategory $category): bool
    {
        return $user->isAdmin();
    }
}
