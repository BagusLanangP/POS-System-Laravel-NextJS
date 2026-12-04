<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Shift;
use App\Models\User;

/**
 * Hanya kasir yang membuka shift (doc.md bagian 6). Supervisor dan kepala
 * toko melihat shift gerainya dan boleh menutup paksa shift yang ditinggal.
 */
class ShiftPolicy
{
    public function open(User $user): bool
    {
        return $user->role === Role::Cashier && $user->outlet_id !== null;
    }

    public function view(User $user, Shift $shift): bool
    {
        return $shift->cashier_id === $user->id || $this->supervises($user, $shift);
    }

    public function viewAny(User $user): bool
    {
        return $user->role !== Role::Cashier;
    }

    public function close(User $user, Shift $shift): bool
    {
        return $shift->cashier_id === $user->id
            || ($user->role->canApproveVoid() && $user->canAccessOutlet($shift->outlet_id));
    }

    /**
     * Hitung buta: kasir baru melihat expected_cash setelah shift-nya ditutup.
     */
    public function viewExpectedCash(User $user, Shift $shift): bool
    {
        return $user->role !== Role::Cashier || ! $shift->isOpen();
    }

    private function supervises(User $user, Shift $shift): bool
    {
        return $user->role !== Role::Cashier && $user->canAccessOutlet($shift->outlet_id);
    }
}
