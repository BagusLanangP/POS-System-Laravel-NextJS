<?php

namespace App\Repositories\Contracts;

use App\Enums\CashDirection;
use App\Models\CashCategory;
use Illuminate\Support\Collection;

interface CashCategoryRepositoryInterface extends RepositoryInterface
{
    /**
     * @return Collection<int, CashCategory>
     */
    public function ordered(): Collection;

    public function nameExists(string $name, CashDirection $direction, ?int $exceptId = null): bool;
}
