<?php

namespace App\Services;

use App\DTOs\StockLine;
use App\Enums\StockMovementType;
use App\Exceptions\StockAlreadyInitializedException;
use App\Models\Outlet;
use App\Models\StockBalance;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Satu-satunya pintu untuk mengubah stok: menulis stock_movements dan
 * memperbarui stock_balances (qty dan modal rata-rata) di transaksi yang sama.
 *
 * Satu transaksi sebaiknya memanggil StockService sekali saja. Kalau harus lebih dari sekali,
 * kunci dulu gabungan semua product_id lewat StockRepositoryInterface::lockBalances
 * (seperti StockOpnameService), supaya urutan kunci tetap naik dan tidak deadlock.
 */
class StockService
{
    public function __construct(
        private readonly StockRepositoryInterface $stock,
        private readonly AuditService $audit,
    ) {}

    /**
     * Modal rata-rata tertimbang setelah barang masuk, dibulatkan ke rupiah.
     * Kalau stok saat ini nol atau minus, modal lama tidak bermakna: pakai modal masuk.
     * Modal lama 0 berarti modal belum diketahui, jadi diganti modal masuk (tidak ikut dirata-rata).
     */
    public static function averageCost(int $currentQty, int $currentAvg, int $inQty, int $inCost): int
    {
        if ($currentQty <= 0 || $currentAvg === 0) {
            return $inCost;
        }

        return (int) round(($currentQty * $currentAvg + $inQty * $inCost) / ($currentQty + $inQty));
    }

    /**
     * Terapkan mutasi stok. Semua baris tersimpan, atau tidak sama sekali.
     *
     * Satu transaksi sebaiknya memanggil StockService sekali saja. Kalau harus lebih dari sekali,
     * kunci dulu gabungan semua product_id lewat StockRepositoryInterface::lockBalances
     * (seperti StockOpnameService), supaya urutan kunci tetap naik dan tidak deadlock.
     *
     * @param  list<StockLine>  $lines
     * @return array<int, int> product_id => unit_cost yang dipakai (baris terakhir per produk)
     */
    public function apply(
        int $outletId,
        array $lines,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
    ): array {
        foreach ($lines as $line) {
            if (self::requiresUnitCost($line->type) && $line->unitCost === null) {
                throw new InvalidArgumentException(
                    "Mutasi {$line->type->value} untuk produk {$line->productId} wajib punya unit_cost."
                );
            }

            if (! self::hasValidDirection($line)) {
                throw new InvalidArgumentException(
                    "Arah qty_change {$line->qtyChange} tidak sah untuk mutasi {$line->type->value} produk {$line->productId}."
                );
            }
        }

        $userId = auth()->id()
            ?? throw new LogicException('Mutasi stok butuh user yang login (created_by). Login dulu sebelum memanggil StockService.');

        // Urut product_id (stabil) supaya urutan penulisan sama dengan urutan kunci.
        usort($lines, fn (StockLine $a, StockLine $b): int => $a->productId <=> $b->productId);

        return DB::transaction(function () use ($outletId, $lines, $referenceType, $referenceId, $note, $userId): array {
            $balances = $this->stock->lockBalances(
                $outletId,
                array_map(fn (StockLine $line): int => $line->productId, $lines),
            );

            $costs = [];

            foreach ($lines as $line) {
                $balance = $balances[$line->productId];
                $unitCost = self::requiresUnitCost($line->type) ? $line->unitCost : $balance->avg_cost;

                if ($line->type === StockMovementType::Initial || $line->type === StockMovementType::Receive) {
                    $balance->avg_cost = self::averageCost($balance->qty, $balance->avg_cost, $line->qtyChange, $unitCost);
                }

                $this->stock->createMovement([
                    'outlet_id' => $outletId,
                    'product_id' => $line->productId,
                    'type' => $line->type,
                    'qty_change' => $line->qtyChange,
                    'unit_cost' => $unitCost,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'note' => $note,
                    'created_by' => $userId,
                ]);

                $balance->qty += $line->qtyChange;
                $balance->updated_at = now();
                $this->stock->saveBalance($balance);

                $costs[$line->productId] = $unitCost;
            }

            return $costs;
        });
    }

    /**
     * Isi stok awal gerai. Hanya untuk produk yang belum punya mutasi sama sekali;
     * koreksi berikutnya lewat stock opname. Semua baris tersimpan, atau tidak sama sekali.
     *
     * @param  array<int, array{qty: int, unit_cost: ?int}>  $items  product_id => item
     * @return Collection<int, StockBalance>
     *
     * @throws StockAlreadyInitializedException
     */
    public function initialize(Outlet $outlet, array $items): Collection
    {
        return DB::transaction(function () use ($outlet, $items): Collection {
            $productIds = array_keys($items);

            // Kunci dulu supaya dua permintaan stok awal yang bersamaan tidak lolos cek di bawah.
            $this->stock->lockBalances($outlet->id, $productIds);

            $initialized = $this->stock->productIdsWithMovements($outlet->id, $productIds);
            if ($initialized !== []) {
                throw new StockAlreadyInitializedException($initialized);
            }

            $lines = [];
            $audit = [];
            foreach ($items as $productId => $item) {
                $unitCost = $item['unit_cost'] ?? 0;
                $lines[] = new StockLine($productId, StockMovementType::Initial, $item['qty'], $unitCost);
                $audit[] = ['product_id' => $productId, 'qty' => $item['qty'], 'unit_cost' => $unitCost];
            }

            $this->apply($outlet->id, $lines);

            $this->audit->record('stock.initialized', $outlet, [
                'outlet_id' => $outlet->id,
                'items' => $audit,
            ]);

            return $this->stock->balancesWithProduct($outlet->id, $productIds);
        });
    }

    /**
     * Catat penjualan: stok berkurang dengan modal rata-rata saat ini (boleh minus).
     *
     * @param  array<int, int>  $qtyByProduct  product_id => qty terjual (positif)
     * @return array<int, int> product_id => unit_cost
     */
    public function recordSale(int $outletId, int $saleId, array $qtyByProduct): array
    {
        $lines = [];
        foreach ($qtyByProduct as $productId => $qty) {
            if ($qty <= 0) {
                throw new InvalidArgumentException("Qty terjual produk {$productId} harus lebih dari 0.");
            }
            $lines[] = new StockLine($productId, StockMovementType::Sale, -$qty);
        }

        return $this->apply($outletId, $lines, 'sale', $saleId);
    }

    /**
     * Batalkan penjualan: stok kembali dengan modal saat terjual.
     *
     * @param  array<int, array{qty: int, unit_cost: int}>  $items  product_id => item
     */
    public function recordVoid(int $outletId, int $saleId, array $items): void
    {
        $lines = [];
        foreach ($items as $productId => $item) {
            if ($item['qty'] <= 0) {
                throw new InvalidArgumentException("Qty void produk {$productId} harus lebih dari 0.");
            }
            $lines[] = new StockLine($productId, StockMovementType::Void, $item['qty'], $item['unit_cost']);
        }

        $this->apply($outletId, $lines, 'sale', $saleId);
    }

    private static function hasValidDirection(StockLine $line): bool
    {
        return match ($line->type) {
            StockMovementType::Initial, StockMovementType::Receive, StockMovementType::Void => $line->qtyChange > 0,
            StockMovementType::Sale => $line->qtyChange < 0,
            StockMovementType::Adjustment => $line->qtyChange !== 0,
        };
    }

    private static function requiresUnitCost(StockMovementType $type): bool
    {
        return in_array($type, [StockMovementType::Initial, StockMovementType::Receive, StockMovementType::Void], true);
    }
}
