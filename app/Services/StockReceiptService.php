<?php

namespace App\Services;

use App\DTOs\StockLine;
use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Repositories\Contracts\SupplierRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Penerimaan barang: dokumen StockReceipt plus mutasi `receive` yang menaikkan
 * stok dan memperbarui modal rata-rata.
 */
class StockReceiptService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly AuditService $audit,
        private readonly SupplierRepositoryInterface $suppliers,
    ) {}

    /**
     * Simpan penerimaan barang. Dokumen, mutasi, dan audit tersimpan bersama, atau tidak sama sekali.
     *
     * @param  array{supplier_id?: ?int, document_no?: ?string, note?: ?string}  $header
     * @param  list<array{product_id: int, qty: int, unit_cost: int}>  $items
     */
    public function create(Outlet $outlet, array $header, array $items): StockReceipt
    {
        return DB::transaction(function () use ($outlet, $header, $items): StockReceipt {
            $totalCost = 0;
            $lines = [];
            foreach ($items as $item) {
                $totalCost += $item['qty'] * $item['unit_cost'];
                $lines[] = new StockLine($item['product_id'], StockMovementType::Receive, $item['qty'], $item['unit_cost']);
            }

            /** @var ?Supplier $supplier */
            $supplier = isset($header['supplier_id']) ? $this->suppliers->findOrFail($header['supplier_id']) : null;

            // Append-only (trigger DB): total_cost dihitung sebelum INSERT, tidak di-update.
            $receipt = StockReceipt::query()->create([
                'outlet_id' => $outlet->id,
                'supplier_id' => $supplier?->id,
                // Salinan nama saat ini: riwayat tidak berubah kalau supplier diganti nama.
                'supplier_name' => $supplier?->name,
                'document_no' => $header['document_no'] ?? null,
                'note' => $header['note'] ?? null,
                'total_cost' => $totalCost,
                'created_by' => auth()->id(),
            ]);

            $this->stock->apply($outlet->id, $lines, 'stock_receipt', $receipt->id);

            $this->audit->record('stock.received', $receipt, [
                'outlet_id' => $outlet->id,
                'receipt_id' => $receipt->id,
                'item_count' => count($items),
                'total_cost' => $totalCost,
            ]);

            return $this->loadDetail($receipt);
        });
    }

    /**
     * Daftar penerimaan gerai, terbaru dulu. Baris barang tidak dimuat, hanya jumlahnya.
     *
     * @return LengthAwarePaginator<int, StockReceipt>
     */
    public function paginate(Outlet $outlet, int $perPage): LengthAwarePaginator
    {
        return StockReceipt::query()
            ->where('outlet_id', $outlet->id)
            ->with('creator')
            ->withCount('movements')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Muat baris barang (urut input) dan pembuat untuk tampilan detail.
     */
    public function loadDetail(StockReceipt $receipt): StockReceipt
    {
        return $receipt->load([
            'movements' => fn (HasMany $query) => $query->orderBy('id')->with('product'),
            'creator',
        ]);
    }
}
