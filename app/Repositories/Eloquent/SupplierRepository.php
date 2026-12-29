<?php

namespace App\Repositories\Eloquent;

use App\Models\Supplier;
use App\Repositories\Contracts\SupplierRepositoryInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class SupplierRepository extends BaseRepository implements SupplierRepositoryInterface
{
    protected function model(): Model
    {
        return new Supplier;
    }

    public function ordered(): Collection
    {
        return Supplier::query()->orderByRaw('lower(name)')->get();
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return Supplier::query()
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }
}
