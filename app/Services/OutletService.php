<?php

namespace App\Services;

use App\DTOs\OutletData;
use App\Models\Outlet;
use App\Models\User;
use App\Repositories\Contracts\OutletRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class OutletService
{
    public function __construct(
        private readonly OutletRepositoryInterface $outlets,
        private readonly UserRepositoryInterface $users,
    ) {}

    /**
     * Admin melihat semua gerai. Role lain hanya gerainya sendiri.
     */
    public function paginateFor(User $actor, int $perPage): LengthAwarePaginator
    {
        return $this->outlets->paginate(
            $perPage,
            $actor->isAdmin() ? null : $actor->outlet_id,
        );
    }

    public function create(OutletData $data): Outlet
    {
        /** @var Outlet */
        return $this->outlets->create($data->toAttributes());
    }

    /**
     * Gerai yang dinonaktifkan langsung mengeluarkan semua user-nya,
     * karena login ke gerai nonaktif juga ditolak.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Outlet $outlet, array $attributes): Outlet
    {
        return DB::transaction(function () use ($outlet, $attributes): Outlet {
            $wasActive = $outlet->is_active;

            /** @var Outlet $outlet */
            $outlet = $this->outlets->update($outlet, $attributes);

            if ($wasActive && ! $outlet->is_active) {
                $this->users->revokeTokensForOutlet($outlet->id);
            }

            return $outlet;
        });
    }
}
