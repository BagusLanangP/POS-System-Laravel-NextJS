<?php

namespace App\Repositories\Contracts;

use App\Models\CashMovement;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

interface CashMovementRepositoryInterface extends RepositoryInterface
{
    public function findByClientUuid(string $clientUuid): ?CashMovement;

    public function lockById(int $id): CashMovement;

    /**
     * Semua catatan shift, termasuk yang dibatalkan, urut waktu.
     *
     * @return Collection<int, CashMovement>
     */
    public function listForShift(int $shiftId): Collection;

    /**
     * Total yang tidak dibatalkan.
     *
     * @return array{other_cash_in: int, other_cash_out: int}
     */
    public function totalsForShift(int $shiftId): array;

    /**
     * Per kasir, untuk shift yang dibuka di rentang [$from, $until).
     *
     * @return Collection<int, \stdClass> keyed by cashier_id
     */
    public function totalsByCashier(int $outletId, CarbonInterface $from, CarbonInterface $until): Collection;

    /**
     * @return Collection<int, CashMovement>
     */
    public function listForShiftsOpenedBetween(int $outletId, CarbonInterface $from, CarbonInterface $until, ?int $cashierId): Collection;
}
