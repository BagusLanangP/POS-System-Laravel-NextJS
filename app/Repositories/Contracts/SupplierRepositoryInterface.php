<?php

namespace App\Repositories\Contracts;

use App\Models\Supplier;
use Illuminate\Support\Collection;

interface SupplierRepositoryInterface extends RepositoryInterface
{
    /**
     * @return Collection<int, Supplier>
     */
    public function ordered(): Collection;

    public function nameExists(string $name, ?int $exceptId = null): bool;
}
