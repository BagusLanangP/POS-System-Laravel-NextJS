<?php

namespace App\Services;

use App\DTOs\CartRemovalInput;
use App\Enums\CartRemovalKind;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use App\Repositories\Contracts\CartRemovalRepositoryInterface;
use App\Repositories\Contracts\ProductRepositoryInterface;
use App\Repositories\Contracts\PromoRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Catatan barang yang dikurangi dari keranjang sebelum dibayar (hapus baris,
 * kurangi qty, batal transaksi). Kasir tetap bebas menghapus; catatan ini
 * bahan laporan supaya pola yang tidak wajar terlihat.
 *
 * Seperti penjualan, client hanya mengirim product_id dan qty; nilai rupiah
 * dihitung di sini dari harga gerai dan promo yang berjalan.
 */
class CartRemovalService
{
    public function __construct(
        private readonly CartRemovalRepositoryInterface $removals,
        private readonly ProductRepositoryInterface $products,
        private readonly PromoRepositoryInterface $promos,
        private readonly AuditService $audit,
    ) {}

    /**
     * Kiriman ulang aman: kejadian dengan client_uuid yang sudah tercatat diabaikan.
     *
     * @param  list<CartRemovalInput>  $events
     * @return int jumlah kejadian baru yang tersimpan
     */
    public function record(User $cashier, Shift $shift, array $events): int
    {
        /** @var Outlet $outlet */
        $outlet = $shift->outlet;
        $now = CarbonImmutable::now();
        $openedAt = CarbonImmutable::instance($shift->opened_at);
        $prices = [];

        $rows = [];
        foreach ($events as $event) {
            [$unitPrice, $unitDiscount] = $prices[$event->productId] ??= $this->priceOf($event->productId, $outlet->id);

            // Jam PC kasir bisa salah; jangan biarkan kejadian jatuh di luar shift-nya.
            $occurredAt = $event->occurredAt->max($openedAt)->min($now);

            $rows[] = [
                'client_uuid' => strtolower($event->clientUuid),
                'outlet_id' => $outlet->id,
                'shift_id' => $shift->id,
                'cashier_id' => $cashier->id,
                'product_id' => $event->productId,
                'kind' => $event->kind->value,
                'batch_uuid' => $event->batchUuid !== null ? strtolower($event->batchUuid) : null,
                'reason' => $event->reason?->value,
                'qty' => $event->qty,
                'unit_price' => $unitPrice,
                'unit_discount' => $unitDiscount,
                'line_value' => $event->qty * ($unitPrice - $unitDiscount),
                'business_date' => $outlet->businessDate($occurredAt)->toDateString(),
                'occurred_at' => $occurredAt,
                'created_at' => $now,
            ];
        }

        return DB::transaction(function () use ($rows, $shift): int {
            $cancelled = collect($rows)->where('kind', CartRemovalKind::CartCancelled->value)->groupBy('batch_uuid');
            $known = $this->removals->existingBatches($cancelled->keys()->all());

            $inserted = $this->removals->insertIgnoringDuplicates($rows);

            // Pembatalan seluruh transaksi lebih jarang dan lebih penting: ikut masuk log aktivitas.
            foreach ($cancelled->except($known) as $batchUuid => $lines) {
                /** @var Collection<int, array<string, mixed>> $lines */
                $this->audit->record('sale.cancelled', $shift, [
                    'batch_uuid' => $batchUuid,
                    'reason' => $lines->first()['reason'],
                    'item_count' => $lines->count(),
                    'qty_total' => $lines->sum('qty'),
                    'value' => $lines->sum('line_value'),
                ]);
            }

            return $inserted;
        });
    }

    /**
     * Harga gerai dan potongan promo per unit. Produk yang harganya sudah
     * dihapus tetap dicatat dengan nilai 0.
     *
     * @return array{0: int, 1: int}
     */
    private function priceOf(int $productId, int $outletId): array
    {
        $price = $this->products->findWithPriceById($productId, $outletId)?->getAttribute('price');
        if ($price === null) {
            return [0, 0];
        }

        $price = (int) $price;
        $discount = $this->promos->findRunning($productId, $outletId)?->discountFor($price) ?? 0;

        return [$price, $discount];
    }
}
