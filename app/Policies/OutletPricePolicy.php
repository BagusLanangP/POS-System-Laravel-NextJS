<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;

/**
 * Harga gerai (BP-04): semua role boleh melihat harga gerainya,
 * tetapi hanya admin (semua gerai) dan kepala toko (gerainya) yang boleh mengubah.
 */
class OutletPricePolicy
{
    public function viewAny(User $user, Outlet $outlet): bool
    {
        return $user->canAccessOutlet($outlet->id);
    }

    public function manage(User $user, Outlet $outlet): bool
    {
        return $user->isAdmin()
            || ($user->role === Role::StoreHead && $user->canAccessOutlet($outlet->id));
    }
}
