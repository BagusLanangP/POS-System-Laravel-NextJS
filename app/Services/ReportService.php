<?php

namespace App\Services;

use App\Models\CartRemoval;
use App\Models\Outlet;
use App\Models\User;
use App\Repositories\Contracts\CartRemovalRepositoryInterface;
use App\Repositories\Contracts\CashMovementRepositoryInterface;
use App\Repositories\Contracts\ReportRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan harian (BP-11). Penjualan dikelompokkan menurut business_date, shift
 * menurut tanggal opened_at di zona waktu gerai. Hanya sale completed yang
 * dihitung sebagai penjualan; void dilaporkan terpisah.
 */
class ReportService
{
    private const METRICS = [
        'sales_count', 'gross_total', 'discount_total', 'net_total',
        'cash_net', 'qris_total', 'edc_total', 'void_count', 'void_total',
    ];

    public function __construct(
        private readonly ReportRepositoryInterface $reports,
        private readonly CartRemovalRepositoryInterface $removals,
        private readonly CashMovementRepositoryInterface $movements,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dailyOutlet(Outlet $outlet, ?string $date): array
    {
        $date ??= $this->today($outlet);

        return [
            ...$this->header($outlet, $date),
            ...$this->metrics($this->reports->salesByCashier($outlet->id, $date)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dailyCashier(Outlet $outlet, ?string $date): array
    {
        $date ??= $this->today($outlet);
        [$from, $until] = $this->dayRange($outlet, $date);

        $sales = $this->reports->salesByCashier($outlet->id, $date);
        $shifts = $this->reports->shiftsByCashier($outlet->id, $from, $until);
        $movements = $this->movements->totalsByCashier($outlet->id, $from, $until);
        $removals = $this->removals->totalsByCashier($outlet->id, $date);

        // Kasir muncul kalau punya transaksi, membuka shift, atau menghapus barang pada tanggal itu.
        $cashiers = User::query()
            ->whereKey($sales->keys()->merge($shifts->keys())->merge($removals->keys())->unique()->values())
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(function (User $cashier) use ($sales, $shifts, $removals, $movements): array {
                $shift = $shifts->get($cashier->id);
                $removal = $removals->get($cashier->id);
                $movement = $movements->get($cashier->id);

                return [
                    'cashier' => $cashier->only(['id', 'name', 'username']),
                    ...$this->metrics($sales->only([$cashier->id])),
                    'shift_count' => (int) ($shift->shift_count ?? 0),
                    'open_shift_count' => (int) ($shift->open_shift_count ?? 0),
                    'cash_difference' => isset($shift->cash_difference) ? (int) $shift->cash_difference : null,
                    'movement_in' => (int) ($movement->total_in ?? 0),
                    'movement_out' => (int) ($movement->total_out ?? 0),
                    'movement_cancelled_count' => (int) ($movement->cancelled_count ?? 0),
                    'removal_count' => (int) ($removal->removal_count ?? 0),
                    'cancel_count' => (int) ($removal->cancel_count ?? 0),
                    'removal_total' => (int) ($removal->removal_total ?? 0),
                ];
            })
            ->all();

        return [...$this->header($outlet, $date), 'cashiers' => $cashiers];
    }

    /**
     * Rincian barang yang dihapus dari keranjang sebelum dibayar.
     *
     * @return array<string, mixed>
     */
    public function cartRemovals(Outlet $outlet, ?string $date, ?int $cashierId): array
    {
        $date ??= $this->today($outlet);

        $items = $this->removals->listForDate($outlet->id, $date, $cashierId)->map(fn (CartRemoval $row): array => [
            'id' => $row->id,
            'occurred_at' => $row->occurred_at->toIso8601String(),
            'shift_id' => $row->shift_id,
            'cashier' => $row->cashier?->only(['id', 'name', 'username']),
            'product' => $row->product?->only(['id', 'sku', 'name']),
            'kind' => $row->kind->value,
            'batch_uuid' => $row->batch_uuid,
            'reason' => $row->reason?->value,
            'qty' => $row->qty,
            'unit_price' => $row->unit_price,
            'unit_discount' => $row->unit_discount,
            'line_value' => $row->line_value,
        ])->all();

        return [...$this->header($outlet, $date), 'items' => $items];
    }

    /**
     * Rincian kas masuk/keluar, menurut tanggal buka shift (sama dengan selisih kas).
     *
     * @return array<string, mixed>
     */
    public function cashMovements(Outlet $outlet, ?string $date, ?int $cashierId): array
    {
        $date ??= $this->today($outlet);
        [$from, $until] = $this->dayRange($outlet, $date);

        $items = $this->movements->listForShiftsOpenedBetween($outlet->id, $from, $until, $cashierId);

        return [...$this->header($outlet, $date), 'items' => $items];
    }

    /**
     * @return array{0: Carbon, 1: Carbon} awal dan akhir hari gerai dalam UTC
     */
    private function dayRange(Outlet $outlet, string $date): array
    {
        $from = Carbon::createFromFormat('Y-m-d', $date, $outlet->timezone)->startOfDay();

        return [$from->copy()->utc(), $from->copy()->addDay()->utc()];
    }

    private function today(Outlet $outlet): string
    {
        return now($outlet->timezone)->toDateString();
    }

    /**
     * @return array{outlet: array<string, mixed>, date: string}
     */
    private function header(Outlet $outlet, string $date): array
    {
        return ['outlet' => $outlet->only(['id', 'code', 'name']), 'date' => $date];
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return array<string, int>
     */
    private function metrics(Collection $rows): array
    {
        $totals = [];
        foreach (self::METRICS as $metric) {
            $totals[$metric] = (int) $rows->sum(fn (object $row) => (int) $row->{$metric});
        }

        $totals['average_per_sale'] = $totals['sales_count'] > 0
            ? (int) round($totals['net_total'] / $totals['sales_count'])
            : 0;

        return $totals;
    }
}
