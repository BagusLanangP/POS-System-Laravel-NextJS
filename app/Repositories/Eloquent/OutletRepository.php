<?php

namespace App\Repositories\Eloquent;

use App\Models\Outlet;
use App\Repositories\Contracts\OutletRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

class OutletRepository extends BaseRepository implements OutletRepositoryInterface
{
    protected function model(): Model
    {
        return new Outlet;
    }

    public function paginate(int $perPage, ?int $onlyId = null): LengthAwarePaginator
    {
        return Outlet::query()
            ->when($onlyId !== null, fn ($query) => $query->whereKey($onlyId))
            ->orderBy('code')
            ->paginate($perPage);
    }
}
