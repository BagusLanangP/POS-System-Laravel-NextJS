<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\ShiftStatus;
use App\Exceptions\ShiftAlreadyOpenException;
use App\Exceptions\ShiftNotOpenException;
use App\Models\Shift;
use App\Models\User;
use App\Repositories\Contracts\CartRemovalRepositoryInterface;
use App\Repositories\Contracts\CashMovementRepositoryInterface;
use App\Repositories\Contracts\ShiftRepositoryInterface;
use App\Support\QueryErrors;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Buka dan tutup shift kasir. Satu kasir hanya boleh punya satu shift
 * terbuka (dijaga juga oleh index unik parsial shifts_one_open_per_cashier).
 */
class ShiftService
{
    public function __construct(
        private readonly ShiftRepositoryInterface $shifts,
        private readonly AuditService $audit,
        private readonly CartRemovalRepositoryInterface $removals,
        private readonly CashMovementRepositoryInterface $movements,
    ) {}

    public function current(User $user): ?Shift
    {
        return $this->shifts->findOpenForCashier($user->id)?->load(['cashier', 'outlet']);
    }

    /**
     * Supervisor dan kepala toko: shift gerainya. Admin: semua gerai.
     *
     * @return LengthAwarePaginator<int, Shift>
     */
    public function paginate(User $user, ?ShiftStatus $status, int $perPage): LengthAwarePaginator
    {
        return $this->shifts->paginate($user->isAdmin() ? null : $user->outlet_id, $status, $perPage);
    }

    /**
     * @return array{shift: Shift, sales_count: int, void_count: int, totals_by_method: array<string, int>, cash_in: int, change_out: int, removal_count: int, cancel_count: int, removal_total: int, other_cash_in: int, other_cash_out: int}
     */
    public function summary(Shift $shift): array
    {
        $totals = $this->shifts->salesTotals($shift);

        return [
            'shift' => $shift->load(['cashier', 'outlet']),
            'sales_count' => $totals['sales_count'],
            'void_count' => $totals['void_count'],
            'totals_by_method' => $totals['totals_by_method'],
            'cash_in' => $totals['totals_by_method'][PaymentMethod::Cash->value],
            'change_out' => $totals['change_out'],
            // Barang dihapus dari keranjang sebelum dibayar (lihat CartRemovalService).
            ...$this->removals->totalsForShift($shift->id),
            // Kas masuk/keluar di luar penjualan (lihat CashMovementService).
            ...$this->movements->totalsForShift($shift->id),
        ];
    }

    public function open(User $user, int $openingCash): Shift
    {
        try {
            $shift = DB::transaction(function () use ($user, $openingCash): Shift {
                if ($this->shifts->findOpenForCashier($user->id, lock: true) !== null) {
                    throw new ShiftAlreadyOpenException;
                }

                $shift = $this->shifts->create([
                    'outlet_id' => $user->outlet_id,
                    'cashier_id' => $user->id,
                    'opened_at' => now(),
                    'opening_cash' => $openingCash,
                    'expected_cash' => $openingCash,
                    'status' => ShiftStatus::Open,
                ]);

                $this->audit->record('shift.opened', $shift, ['opening_cash' => $openingCash]);

                return $shift;
            });
        } catch (QueryException $e) {
            if (QueryErrors::isUniqueViolation($e, 'shifts_one_open_per_cashier')) {
                throw new ShiftAlreadyOpenException;
            }

            throw $e;
        }

        return $shift->refresh()->load(['cashier', 'outlet']);
    }

    public function close(User $actor, Shift $shift, int $countedCash, ?string $note): Shift
    {
        $closed = DB::transaction(function () use ($actor, $shift, $countedCash, $note): Shift {
            $locked = $this->shifts->lockById($shift->id);

            if (! $locked->isOpen()) {
                throw new ShiftNotOpenException;
            }

            $locked->fill([
                'counted_cash' => $countedCash,
                'closed_at' => now(),
                'status' => ShiftStatus::Closed,
                'closing_note' => $note,
            ]);
            $this->shifts->save($locked);
            $locked->refresh();

            $this->audit->record('shift.closed', $locked, [
                'counted_cash' => $locked->counted_cash,
                'expected_cash' => $locked->expected_cash,
                'difference' => $locked->difference,
                'closed_by' => $actor->id,
            ]);

            return $locked;
        });

        return $closed->load(['cashier', 'outlet']);
    }
}
