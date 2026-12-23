<?php

namespace App\Services;

use App\Exceptions\CashMovementAlreadyCancelledException;
use App\Exceptions\ClientUuidConflictException;
use App\Exceptions\ShiftNotOpenException;
use App\Exceptions\ShiftStaleException;
use App\Models\CashCategory;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Repositories\Contracts\CashMovementRepositoryInterface;
use App\Repositories\Contracts\ShiftRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kas masuk/keluar di luar penjualan. Setiap catatan langsung menyesuaikan
 * expected_cash shift, sehingga rumus selisih tidak berubah. Nominal keluar
 * sengaja tidak dibandingkan dengan isi laci: penolakan bisa dipakai menebak
 * expected_cash dan merusak hitung buta.
 */
class CashMovementService
{
    public function __construct(
        private readonly CashMovementRepositoryInterface $movements,
        private readonly ShiftRepositoryInterface $shifts,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return Collection<int, CashMovement>
     */
    public function listForShift(Shift $shift): Collection
    {
        return $this->movements->listForShift($shift->id);
    }

    /**
     * Kiriman ulang dengan client_uuid dan isi yang sama mengembalikan catatan
     * lama (wasRecentlyCreated = false).
     */
    public function record(Shift $shift, string $clientUuid, CashCategory $category, int $amount, string $note): CashMovement
    {
        $clientUuid = strtolower($clientUuid);

        $movement = DB::transaction(function () use ($shift, $clientUuid, $category, $amount, $note): CashMovement {
            // Lock shift dulu (sama dengan void dan tutup shift) supaya kiriman ganda antre di sini.
            $locked = $this->shifts->lockById($shift->id);

            $existing = $this->movements->findByClientUuid($clientUuid);
            if ($existing !== null) {
                if ($existing->shift_id !== $locked->id || $existing->category_id !== $category->id
                    || $existing->amount !== $amount || $existing->note !== $note) {
                    throw new ClientUuidConflictException('Catatan ini sudah tersimpan dengan isi berbeda. Periksa daftar kas.');
                }

                return $existing;
            }

            $this->assertWritable($locked);

            /** @var CashMovement $movement */
            $movement = $this->movements->create([
                'client_uuid' => $clientUuid,
                'outlet_id' => $locked->outlet_id,
                'shift_id' => $locked->id,
                'cashier_id' => $locked->cashier_id,
                'category_id' => $category->id,
                'direction' => $category->direction,
                'amount' => $amount,
                'note' => $note,
            ]);

            $this->shifts->addExpectedCash($locked, $category->direction->signed($amount));
            $this->audit->record('cash.recorded', $movement, $this->auditPayload($movement, $category->name));

            return $movement;
        });

        return $movement->load('category');
    }

    public function cancel(CashMovement $movement, string $reason): CashMovement
    {
        $cancelled = DB::transaction(function () use ($movement, $reason): CashMovement {
            $shift = $this->shifts->lockById($movement->shift_id);
            $locked = $this->movements->lockById($movement->id);

            if ($locked->cancelled_at !== null) {
                throw new CashMovementAlreadyCancelledException;
            }

            $this->assertWritable($shift);

            $locked->fill(['cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            $this->shifts->addExpectedCash($shift, -$locked->direction->signed($locked->amount));
            $this->audit->record('cash.cancelled', $locked, [
                ...$this->auditPayload($locked, $locked->category->name),
                'reason' => $reason,
            ]);

            return $locked;
        });

        return $cancelled->load('category');
    }

    private function assertWritable(Shift $shift): void
    {
        if (! $shift->isOpen()) {
            throw new ShiftNotOpenException;
        }

        if ($shift->isStale()) {
            throw new ShiftStaleException;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function auditPayload(CashMovement $movement, string $categoryName): array
    {
        return [
            'direction' => $movement->direction->value,
            'category' => $categoryName,
            'amount' => $movement->amount,
            'note' => $movement->note,
        ];
    }
}
