<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Exceptions\SaleAlreadyVoidedException;
use App\Exceptions\VoidAuthFailedException;
use App\Exceptions\VoidPinLockedException;
use App\Exceptions\VoidWindowClosedException;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Repositories\Contracts\SaleRepositoryInterface;
use App\Repositories\Contracts\ShiftRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Void seluruh transaksi dengan persetujuan supervisor (doc.md 5.2): stok
 * kembali dengan modal saat terjual, expected_cash shift dikoreksi, audit.
 */
class VoidService
{
    public const MAX_PIN_ATTEMPTS = 5;

    public const PIN_LOCK_SECONDS = 900;

    public function __construct(
        private readonly SaleRepositoryInterface $sales,
        private readonly ShiftRepositoryInterface $shifts,
        private readonly SaleService $saleService,
        private readonly StockService $stock,
        private readonly AuditService $audit,
    ) {}

    public function void(User $cashier, Sale $sale, string $reason, string $supervisorUsername, string $supervisorPin): Sale
    {
        // Di luar transaksi DB: audit percobaan gagal harus tetap tersimpan.
        $approver = $this->authorizeSupervisor($sale, $supervisorUsername, $supervisorPin);

        $sale = DB::transaction(function () use ($cashier, $sale, $reason, $approver): Sale {
            // Urutan lock sama dengan tutup shift (shift dulu) supaya tidak deadlock.
            $shift = $this->shifts->lockById($sale->shift_id);
            $sale = $this->sales->lockById($sale->id);

            if ($sale->status === SaleStatus::Voided) {
                throw new SaleAlreadyVoidedException;
            }

            if (! $shift->isOpen() || $shift->isStale()
                || ! $sale->business_date->isSameDay($sale->outlet->businessDate())) {
                throw new VoidWindowClosedException;
            }

            $this->sales->markVoided($sale, $cashier->id, $approver->id, $reason);

            $items = [];
            foreach ($sale->items as $item) {
                /** @var SaleItem $item */
                $line = $items[$item->product_id] ?? ['qty' => 0, 'unit_cost' => (int) ($item->unit_cost ?? 0)];
                $line['qty'] += $item->qty;
                $items[$item->product_id] = $line;
            }
            $this->stock->recordVoid($sale->outlet_id, $sale->id, $items);

            $cash = $sale->payments->sum(
                fn (SalePayment $p): int => $p->method === PaymentMethod::Cash ? $p->amount : 0,
            );
            $this->shifts->addExpectedCash($shift, -($cash - $sale->change_amount));

            $this->audit->record('sale.voided', $sale, [
                'receipt_no' => $sale->receipt_no,
                'grand_total' => $sale->grand_total,
                'reason' => $reason,
                'approved_by' => $approver->id,
            ]);

            return $sale;
        });

        return $this->saleService->loadDetail($sale);
    }

    private function authorizeSupervisor(Sale $sale, string $username, string $pin): User
    {
        // Kunci berdasarkan username yang dikirim (bukan id user), supaya username
        // fiktif terkunci dengan cara yang sama dan username asli tidak bisa ditebak.
        $key = 'void-pin:'.Str::lower($username);

        if (RateLimiter::tooManyAttempts($key, self::MAX_PIN_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw new VoidPinLockedException("PIN supervisor terkunci. Coba lagi dalam {$minutes} menit.");
        }

        $user = User::query()->where('username', $username)->first();
        $eligible = $user !== null
            && $user->is_active
            && $user->role->canApproveVoid()
            && $user->outlet_id === $sale->outlet_id
            && $user->pin_hash !== null;

        // Hash::check selalu dijalankan supaya waktu respons tidak membedakan username.
        $pinMatches = Hash::check($pin, $eligible ? $user->pin_hash : self::dummyHash());

        if (! $eligible || ! $pinMatches) {
            RateLimiter::hit($key, self::PIN_LOCK_SECONDS);
            $this->audit->record('void.pin_failed', $sale, ['supervisor_username' => $username]);

            throw new VoidAuthFailedException;
        }

        RateLimiter::clear($key);

        return $user;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('void-pin-dummy');
    }
}
