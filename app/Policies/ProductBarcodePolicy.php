<?php

namespace App\Policies;

use App\Models\ProductBarcode;
use App\Models\User;

class ProductBarcodePolicy
{
    public function update(User $user, ProductBarcode $barcode): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ProductBarcode $barcode): bool
    {
        return $user->isAdmin();
    }
}
