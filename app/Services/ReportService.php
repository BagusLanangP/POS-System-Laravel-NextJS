<?php

namespace App\Services;

use App\Models\Outlet;
use App\Models\User;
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

    public function __construct(private readonly ReportRepositoryInterface $reports) {}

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
        $from = Carbon::createFromFormat('Y-m-d', $date, $outlet->timezone)->startOfDay();

        $sales = $this->reports->salesByCashier($outlet->id, $date);
        $shifts = $this->reports->shiftsByCashier($outlet->id, $from->copy()->utc(), $from->copy()->addDay()->utc());

        // Kasir muncul kalau punya transaksi atau membuka shift pada tanggal itu.
        $cashiers = User::query()
            ->whereKey($sales->keys()->merge($shifts->keys())->unique()->values())
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(function (User $cashier) use ($sales, $shifts): array {
                $shift = $shifts->get($cashier->id);

                return [
                    'cashier' => $cashier->only(['id', 'name', 'username']),
                    ...$this->metrics($sales->only([$cashier->id])),
                    'shift_count' => (int) ($shift->shift_count ?? 0),
                    'open_shift_count' => (int) ($shift->open_shift_count ?? 0),
                    'cash_difference' => isset($shift->cash_difference) ? (int) $shift->cash_difference : null,
                ];
            })
            ->all();

        return [...$this->header($outlet, $date), 'cashiers' => $cashiers];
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
