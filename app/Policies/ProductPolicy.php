<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

/**
 * Semua role boleh melihat produk. Hanya admin yang boleh mengubah produk
 * dan barcodenya (BP-03).
 */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Product $product): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->isAdmin();
    }
}
