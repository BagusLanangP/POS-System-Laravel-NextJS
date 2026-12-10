<?php

namespace App\Repositories\Eloquent;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\ShiftStatus;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Repositories\Contracts\ReportRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportRepository implements ReportRepositoryInterface
{
    public function salesByCashier(int $outletId, string $date): Collection
    {
        // Pembayaran dijumlahkan per sale dulu supaya sale dengan dua metode
        // tidak terhitung dua kali. Semuanya satu query, jadi angka total dan
        // angka per metode berasal dari data yang sama persis.
        $payments = SalePayment::query()
            ->whereIn('sale_id', Sale::query()->select('id')->where('outlet_id', $outletId)->whereDate('business_date', $date))
            ->groupBy('sale_id')
            ->select('sale_id')
            ->selectRaw('SUM(amount) FILTER (WHERE method = ?) AS cash', [PaymentMethod::Cash->value])
            ->selectRaw('SUM(amount) FILTER (WHERE method = ?) AS qris', [PaymentMethod::Qris->value])
            ->selectRaw('SUM(amount) FILTER (WHERE method = ?) AS edc', [PaymentMethod::Edc->value]);

        $completed = "FILTER (WHERE sales.status = '".SaleStatus::Completed->value."')";
        $voided = "FILTER (WHERE sales.status = '".SaleStatus::Voided->value."')";

        return DB::table('sales')
            ->leftJoinSub($payments, 'p', 'p.sale_id', '=', 'sales.id')
            ->where('sales.outlet_id', $outletId)
            ->whereDate('sales.business_date', $date)
            ->groupBy('sales.cashier_id')
            ->selectRaw("sales.cashier_id,
                COUNT(*) {$completed} AS sales_count,
                COALESCE(SUM(sales.subtotal) {$completed}, 0) AS gross_total,
                COALESCE(SUM(sales.discount_total) {$completed}, 0) AS discount_total,
                COALESCE(SUM(sales.grand_total) {$completed}, 0) AS net_total,
                COALESCE(SUM(COALESCE(p.cash, 0) - sales.change_amount) {$completed}, 0) AS cash_net,
                COALESCE(SUM(p.qris) {$completed}, 0) AS qris_total,
                COALESCE(SUM(p.edc) {$completed}, 0) AS edc_total,
                COUNT(*) {$voided} AS void_count,
                COALESCE(SUM(sales.grand_total) {$voided}, 0) AS void_total")
            ->get()
            ->keyBy('cashier_id');
    }

    public function shiftsByCashier(int $outletId, CarbonInterface $from, CarbonInterface $until): Collection
    {
        return Shift::query()
            ->toBase()
            ->where('outlet_id', $outletId)
            ->where('opened_at', '>=', $from)
            ->where('opened_at', '<', $until)
            ->groupBy('cashier_id')
            ->select('cashier_id')
            ->selectRaw('COUNT(*) AS shift_count')
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS open_shift_count', [ShiftStatus::Open->value])
            // NULL kalau belum ada shift yang ditutup: selisihnya memang belum diketahui.
            ->selectRaw('SUM(difference) AS cash_difference')
            ->get()
            ->keyBy('cashier_id');
    }
}
