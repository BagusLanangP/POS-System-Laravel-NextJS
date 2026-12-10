<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Promo;
use App\Models\User;

/**
 * Promo (BP-05): admin mengatur semua, kepala toko hanya promo gerainya.
 * Promo semua gerai (outlet_id null) hanya untuk admin.
 */
class PromoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->role === Role::StoreHead;
    }

    public function create(User $user, ?int $outletId): bool
    {
        return $this->manages($user, $outletId);
    }

    public function update(User $user, Promo $promo): bool
    {
        return $this->manages($user, $promo->outlet_id);
    }

    private function manages(User $user, ?int $outletId): bool
    {
        return $user->isAdmin()
            || ($user->role === Role::StoreHead && $outletId !== null && $user->canAccessOutlet($outletId));
    }
}
