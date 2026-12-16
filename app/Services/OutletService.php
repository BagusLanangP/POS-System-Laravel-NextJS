<?php

namespace App\Services;

use App\DTOs\OutletData;
use App\Models\Outlet;
use App\Models\User;
use App\Repositories\Contracts\OutletRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Support\AuditDiff;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class OutletService
{
    /**
     * Field yang perubahannya dicatat di audit outlet.updated.
     */
    private const AUDITED_FIELDS = ['code', 'name', 'timezone', 'year_established', 'phone', 'address', 'description', 'is_active'];

    public function __construct(
        private readonly OutletRepositoryInterface $outlets,
        private readonly UserRepositoryInterface $users,
        private readonly AuditService $audit,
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
        return DB::transaction(function () use ($data): Outlet {
            /** @var Outlet $outlet */
            $outlet = $this->outlets->create($data->toAttributes());

            $this->audit->record('outlet.created', $outlet, [
                'code' => $outlet->code,
                'name' => $outlet->name,
                'timezone' => $outlet->timezone,
                'is_active' => (bool) $outlet->is_active,
            ]);

            return $outlet;
        });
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
            $before = $outlet->only(self::AUDITED_FIELDS);

            /** @var Outlet $outlet */
            $outlet = $this->outlets->update($outlet, $attributes);

            $changes = AuditDiff::between($before, $outlet->only(self::AUDITED_FIELDS), self::AUDITED_FIELDS);
            if ($changes !== null) {
                $this->audit->record('outlet.updated', $outlet, $changes);
            }

            if ($wasActive && ! $outlet->is_active) {
                $this->users->revokeTokensForOutlet($outlet->id);
            }

            return $outlet;
        });
    }
}
