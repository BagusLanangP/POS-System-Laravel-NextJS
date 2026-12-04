<?php

namespace App\Repositories\Eloquent;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use App\Repositories\Contracts\ShiftRepositoryInterface;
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
}
