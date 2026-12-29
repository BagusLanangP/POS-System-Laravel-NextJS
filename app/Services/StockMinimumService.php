<?php

namespace App\Services;

use App\Models\Outlet;
use App\Models\Product;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Support\Facades\DB;

/**
 * Batas stok per produk per gerai. Selama terisi, batas ini menggantikan
 * hitungan otomatis untuk status kritis.
 */
class StockMinimumService
{
    public function __construct(
        private readonly StockRepositoryInterface $stock,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  int|null  $minQty  null = kembali ke hitungan otomatis
     */
    public function set(Outlet $outlet, Product $product, ?int $minQty): void
    {
        DB::transaction(function () use ($outlet, $product, $minQty): void {
            $old = $this->stock->minimum($outlet->id, $product->id);
            if ($old === $minQty) {
                return;
            }

            $this->stock->saveMinimum($outlet->id, $product->id, $minQty);
            $this->audit->record('stock.minimum_changed', $product, [
                'outlet_id' => $outlet->id,
                'old_min_qty' => $old,
                'new_min_qty' => $minQty,
            ]);
        });
    }
}
