<?php

namespace App\Repositories\Eloquent;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\ShiftStatus;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Repositories\Contracts\ShiftRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ShiftRepository implements ShiftRepositoryInterface
{
    public function findOpenForCashier(int $cashierId, bool $lock = false): ?Shift
    {
        $query = Shift::query()
            ->where('cashier_id', $cashierId)
            ->where('status', ShiftStatus::Open);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function lockById(int $id): Shift
    {
        return Shift::query()->lockForUpdate()->findOrFail($id);
    }

    public function create(array $attributes): Shift
    {
        return Shift::query()->create($attributes);
    }

    public function save(Shift $shift): void
    {
        $shift->save();
    }

    public function addExpectedCash(Shift $shift, int $amount): void
    {
        if ($amount === 0) {
            return;
        }

        Shift::query()->whereKey($shift->getKey())->update([
            'expected_cash' => DB::raw('expected_cash + '.(int) $amount),
            'updated_at' => now(),
        ]);
    }

    public function paginate(?int $outletId, ?ShiftStatus $status, int $perPage): LengthAwarePaginator
    {
        return Shift::query()
            ->with(['cashier', 'outlet'])
            ->when($outletId !== null, fn ($q) => $q->where('outlet_id', $outletId))
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function salesTotals(Shift $shift): array
    {
        $sales = Sale::query()
            ->where('shift_id', $shift->id)
            ->where('status', SaleStatus::Completed)
            ->selectRaw('COUNT(*) AS sales_count, COALESCE(SUM(change_amount), 0) AS change_out')
            ->first();

        $byMethod = SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.shift_id', $shift->id)
            ->where('sales.status', SaleStatus::Completed)
            ->groupBy('sale_payments.method')
            ->selectRaw('sale_payments.method, SUM(sale_payments.amount) AS total')
            ->pluck('total', 'method');

        $totals = [];
        foreach (PaymentMethod::cases() as $method) {
            $totals[$method->value] = (int) ($byMethod[$method->value] ?? 0);
        }

        $voidCount = Sale::query()
            ->where('shift_id', $shift->id)
            ->where('status', SaleStatus::Voided)
            ->count();

        return [
            'sales_count' => (int) $sales->sales_count,
            'void_count' => $voidCount,
            'change_out' => (int) $sales->change_out,
            'totals_by_method' => $totals,
        ];
    }
}
