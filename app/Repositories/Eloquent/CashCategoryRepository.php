<?php

namespace App\Repositories\Eloquent;

use App\Enums\CashDirection;
use App\Models\CashCategory;
use App\Repositories\Contracts\CashCategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CashCategoryRepository extends BaseRepository implements CashCategoryRepositoryInterface
{
    protected function model(): Model
    {
        return new CashCategory;
    }

    public function ordered(): Collection
    {
        return CashCategory::query()->orderByDesc('direction')->orderBy('id')->get();
    }

    public function nameExists(string $name, CashDirection $direction, ?int $exceptId = null): bool
    {
        return CashCategory::query()
            ->where('direction', $direction)
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }
}
