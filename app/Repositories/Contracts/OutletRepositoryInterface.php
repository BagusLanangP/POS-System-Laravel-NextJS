<?php

namespace App\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface OutletRepositoryInterface extends RepositoryInterface
{
    /**
     * @param  int|null  $onlyId  Batasi ke satu gerai (untuk user non-admin).
     */
    public function paginate(int $perPage, ?int $onlyId = null): LengthAwarePaginator;
}
