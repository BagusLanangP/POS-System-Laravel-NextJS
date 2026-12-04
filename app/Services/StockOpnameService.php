<?php

namespace App\Services;

use App\DTOs\StockLine;
use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\StockBalance;
use App\Models\StockOpname;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Stock opname: hasil hitung fisik dibandingkan dengan saldo saat disimpan,
 * selisihnya dicatat sebagai mutasi `adjustment`.
 */
class StockOpnameService
{
    public function __construct(
        private readonly StockRepositoryInterface $repository,
        private readonly StockService $stock,
        private readonly AuditService $audit,
    ) {}

    /**
     * Simpan opname. Dokumen, baris, mutasi, dan audit tersimpan bersama, atau tidak sama sekali.
     *
     * @param  array<int, int>  $counted  product_id => qty hasil hitung
     */
    public function create(Outlet $outlet, string $reason, array $counted): StockOpname
    {
        return DB::transaction(function () use ($outlet, $reason, $counted): StockOpname {
            // Kunci saldo lebih dulu: selisih dihitung dari saldo saat simpan, bukan saat hitung,
            // jadi penjualan yang terjadi di antara keduanya tidak ikut "dikoreksi".
            $balances = $this->repository->lockBalances($outlet->id, array_keys($counted));

            $opname = StockOpname::query()->create([
                'outlet_id' => $outlet->id,
                'reason' => $reason,
                'created_by' => auth()->id(),
            ]);

            $lines = [];
            $changed = [];
            foreach ($counted as $productId => $countedQty) {
                $systemQty = $balances[$productId]->qty;
                $difference = $countedQty - $systemQty;

                $opname->items()->create([
                    'product_id' => $productId,
                    'system_qty' => $systemQty,
                    'counted_qty' => $countedQty,
                    'difference' => $difference,
                ]);

                if ($difference !== 0) {
                    $lines[] = new StockLine($productId, StockMovementType::Adjustment, $difference);
                    $changed[] = [
                        'product_id' => $productId,
                        'system_qty' => $systemQty,
                        'counted_qty' => $countedQty,
                        'difference' => $difference,
                    ];
                }
            }

            if ($lines !== []) {
                $this->stock->apply($outlet->id, $lines, 'stock_opname', $opname->id, $reason);
            }

            $this->audit->record('stock.opname', $opname, [
                'outlet_id' => $outlet->id,
                'opname_id' => $opname->id,
                'reason' => $reason,
                'changed' => $changed,
            ]);

            return $this->loadDetail($opname);
        });
    }

    /**
     * Daftar opname gerai, terbaru dulu. Baris barang tidak dimuat, hanya jumlahnya.
     *
     * @return LengthAwarePaginator<int, StockOpname>
     */
    public function paginate(Outlet $outlet, int $perPage): LengthAwarePaginator
    {
        return StockOpname::query()
            ->where('outlet_id', $outlet->id)
            ->with('creator')
            ->withCount('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Muat baris (urut input), mutasi adjustment, dan pembuat untuk tampilan detail.
     * Untuk baris yang cocok (tanpa mutasi) modalnya diambil dari saldo saat ini.
     */
    public function loadDetail(StockOpname $opname): StockOpname
    {
        $opname->load([
            'items' => fn (HasMany $query) => $query->orderBy('id')->with('product'),
            'movements',
            'creator',
        ]);

        $movementCosts = $opname->movements->pluck('unit_cost', 'product_id')->all();
        $matchedIds = $opname->items->pluck('product_id')
            ->reject(fn (int $productId): bool => array_key_exists($productId, $movementCosts))
            ->values()
            ->all();

        $balanceCosts = $matchedIds === [] ? [] : StockBalance::query()
            ->where('outlet_id', $opname->outlet_id)
            ->whereIn('product_id', $matchedIds)
            ->pluck('avg_cost', 'product_id')
            ->all();

        foreach ($opname->items as $item) {
            $item->setAttribute('unit_cost', (int) ($movementCosts[$item->product_id] ?? $balanceCosts[$item->product_id] ?? 0));
        }

        return $opname;
    }
}
