<?php

namespace App\Policies;

use App\Models\Outlet;
use App\Models\User;

class OutletPolicy
{
    /**
     * Semua role boleh melihat daftar. Isinya dibatasi di OutletService.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Outlet $outlet): bool
    {
        return $user->canAccessOutlet($outlet->id);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Outlet $outlet): bool
    {
        return $user->isAdmin();
    }
}
