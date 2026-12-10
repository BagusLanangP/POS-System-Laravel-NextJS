<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Sale;
use App\Models\User;

/**
 * Hanya kasir yang membuat transaksi (doc.md bagian 6). Kasir melihat
 * transaksinya sendiri; supervisor dan kepala toko melihat transaksi
 * gerainya; admin melihat semua.
 */
class SalePolicy
{
    public function create(User $user): bool
    {
        return $user->role === Role::Cashier && $user->outlet_id !== null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Sale $sale): bool
    {
        if ($user->role === Role::Cashier) {
            return $sale->cashier_id === $user->id;
        }

        return $user->canAccessOutlet($sale->outlet_id);
    }

    /**
     * Hanya kasir yang membuat transaksi yang boleh mengajukan void (doc.md 5.2).
     */
    public function void(User $user, Sale $sale): bool
    {
        return $user->role === Role::Cashier && $sale->cashier_id === $user->id;
    }
}
