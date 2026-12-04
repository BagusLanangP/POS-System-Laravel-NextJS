<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;

/**
 * Stok per gerai: semua role boleh melihat qty stok gerainya, tetapi modal
 * (avg_cost, nilai stok) dan perubahan stok hanya untuk admin (semua gerai)
 * dan kepala toko (gerainya).
 */
class StockPolicy
{
    public function viewAny(User $user, Outlet $outlet): bool
    {
        return $user->canAccessOutlet($outlet->id);
    }

    public function viewCost(User $user, Outlet $outlet): bool
    {
        return $this->manage($user, $outlet);
    }

    public function manage(User $user, Outlet $outlet): bool
    {
        return $user->isAdmin()
            || ($user->role === Role::StoreHead && $user->canAccessOutlet($outlet->id));
    }
}
