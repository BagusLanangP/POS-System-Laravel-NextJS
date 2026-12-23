<?php

namespace App\Repositories\Eloquent;

use App\Models\CashMovement;
use App\Models\Shift;
use App\Repositories\Contracts\CashMovementRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CashMovementRepository extends BaseRepository implements CashMovementRepositoryInterface
{
    private const TOTALS = "COALESCE(SUM(amount) FILTER (WHERE direction = 'in' AND cancelled_at IS NULL), 0) AS total_in,
        COALESCE(SUM(amount) FILTER (WHERE direction = 'out' AND cancelled_at IS NULL), 0) AS total_out,
        COUNT(*) FILTER (WHERE cancelled_at IS NOT NULL) AS cancelled_count";

    protected function model(): Model
    {
        return new CashMovement;
    }

    public function findByClientUuid(string $clientUuid): ?CashMovement
    {
        return CashMovement::query()->where('client_uuid', $clientUuid)->first();
    }

    public function lockById(int $id): CashMovement
    {
        return CashMovement::query()->lockForUpdate()->findOrFail($id);
    }

    public function listForShift(int $shiftId): Collection
    {
        return CashMovement::query()->with('category')->where('shift_id', $shiftId)->orderBy('id')->get();
    }

    public function totalsForShift(int $shiftId): array
    {
        $row = CashMovement::query()->where('shift_id', $shiftId)->selectRaw(self::TOTALS)->toBase()->first();

        return ['other_cash_in' => (int) $row->total_in, 'other_cash_out' => (int) $row->total_out];
    }

    public function totalsByCashier(int $outletId, CarbonInterface $from, CarbonInterface $until): Collection
    {
        return $this->openedBetween($outletId, $from, $until)
            ->groupBy('cashier_id')
            ->selectRaw('cashier_id, '.self::TOTALS)
            ->toBase()
            ->get()
            ->keyBy('cashier_id');
    }

    public function listForShiftsOpenedBetween(int $outletId, CarbonInterface $from, CarbonInterface $until, ?int $cashierId): Collection
    {
        return $this->openedBetween($outletId, $from, $until)
            ->with(['category', 'cashier'])
            ->when($cashierId !== null, fn ($query) => $query->where('cashier_id', $cashierId))
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Builder<CashMovement>
     */
    private function openedBetween(int $outletId, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return CashMovement::query()
            ->where('outlet_id', $outletId)
            ->whereIn('shift_id', Shift::query()
                ->select('id')
                ->where('outlet_id', $outletId)
                ->where('opened_at', '>=', $from)
                ->where('opened_at', '<', $until));
    }
}
