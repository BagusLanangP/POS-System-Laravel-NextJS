<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Services\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bandingkan stock_balances (cache) dengan Σ stock_movements (sumber kebenaran).
 * Tanpa --fix hanya melapor; dengan --fix qty disamakan dengan ledger
 * (avg_cost tidak disentuh) dan tiap baris dicatat di audit.
 */
class StockReconcileCommand extends Command
{
    protected $signature = 'stock:reconcile
        {--outlet= : ID gerai yang diperiksa (default semua gerai)}
        {--fix : Samakan saldo dengan ledger}';

    protected $description = 'Cocokkan saldo stok dengan ledger mutasi stok';

    public function handle(StockRepositoryInterface $stock, AuditService $audit): int
    {
        $outletId = $this->outletId();

        if ($outletId === false) {
            $this->error('Gerai tidak ditemukan.');

            return self::FAILURE;
        }

        $mismatches = $stock->ledgerMismatches($outletId);

        if ($mismatches->isEmpty()) {
            $this->info('Semua saldo cocok dengan ledger.');

            return self::SUCCESS;
        }

        if (! $this->option('fix')) {
            $this->printTable($mismatches);
            $this->line('Jalankan dengan --fix untuk menyamakan saldo dengan ledger.');

            return self::SUCCESS;
        }

        $fixed = DB::transaction(fn (): Collection => $this->fix($stock, $audit, $outletId, $mismatches));

        $this->printTable($fixed);
        $this->info("{$fixed->count()} saldo disamakan dengan ledger.");

        return self::SUCCESS;
    }

    /**
     * @return int|null|false null = semua gerai, false = gerai tidak ada
     */
    private function outletId(): int|null|false
    {
        $option = $this->option('outlet');

        if ($option === null) {
            return null;
        }

        if (! ctype_digit((string) $option) || ! Outlet::query()->whereKey((int) $option)->exists()) {
            return false;
        }

        return (int) $option;
    }

    /**
     * Kunci saldo yang selisih (baris yang belum ada dibuat qty 0), lalu baca
     * ulang selisihnya supaya tidak menimpa mutasi yang masuk sementara itu.
     *
     * @param  Collection<int, object>  $mismatches
     * @return Collection<int, object> baris yang diperbaiki
     */
    private function fix(StockRepositoryInterface $stock, AuditService $audit, ?int $outletId, Collection $mismatches): Collection
    {
        $locked = [];

        foreach ($mismatches->groupBy('outlet_id') as $id => $rows) {
            $locked[$id] = $stock->lockBalances((int) $id, $rows->pluck('product_id')->all());
        }

        $fixed = $stock->ledgerMismatches($outletId)
            ->filter(fn (object $row): bool => isset($locked[$row->outlet_id][$row->product_id]))
            ->values();

        $outlets = Outlet::query()->whereKey(array_keys($locked))->get()->keyBy('id');

        foreach ($fixed as $row) {
            $balance = $locked[$row->outlet_id][$row->product_id];
            $balance->qty = $row->ledger_qty;
            $stock->saveBalance($balance);

            $audit->record('stock.reconciled', $outlets[$row->outlet_id], [
                'outlet_id' => $row->outlet_id,
                'product_id' => $row->product_id,
                'old_qty' => $row->balance_qty,
                'new_qty' => $row->ledger_qty,
            ]);
        }

        return $fixed;
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private function printTable(Collection $rows): void
    {
        $this->table(
            ['Gerai', 'SKU', 'Saldo', 'Ledger', 'Selisih'],
            $rows->map(fn (object $row): array => [
                $row->outlet_code,
                $row->sku,
                $row->balance_qty,
                $row->ledger_qty,
                $row->ledger_qty - $row->balance_qty,
            ])->all(),
        );
    }
}
