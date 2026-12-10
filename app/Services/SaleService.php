<?php

namespace App\Services;

use App\DTOs\PaymentInput;
use App\DTOs\SaleItemInput;
use App\DTOs\SaleResult;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\SaleStatus;
use App\Exceptions\ClientUuidConflictException;
use App\Exceptions\DomainException;
use App\Exceptions\NonCashOverpayException;
use App\Exceptions\PaymentInsufficientException;
use App\Exceptions\PriceNotSetException;
use App\Exceptions\ProductInactiveException;
use App\Exceptions\ProductNotFoundException;
use App\Exceptions\ShiftNotOpenException;
use App\Exceptions\ShiftStaleException;
use App\Models\Sale;
use App\Models\User;
use App\Repositories\Contracts\ProductRepositoryInterface;
use App\Repositories\Contracts\SaleRepositoryInterface;
use App\Repositories\Contracts\ShiftRepositoryInterface;
use App\Support\QueryErrors;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Transaksi penjualan (doc.md 5.1). Client hanya mengirim product_id, qty, dan
 * pembayaran; harga dan total selalu dihitung di sini.
 */
class SaleService
{
    public function __construct(
        private readonly SaleRepositoryInterface $sales,
        private readonly ShiftRepositoryInterface $shifts,
        private readonly ProductRepositoryInterface $products,
        private readonly ProductLookupService $lookup,
        private readonly ReceiptNumberService $receiptNumbers,
        private readonly StockService $stock,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  list<SaleItemInput>  $items
     * @param  list<PaymentInput>  $payments
     */
    public function create(User $cashier, string $clientUuid, array $items, array $payments): SaleResult
    {
        $existing = $this->replay($cashier, $clientUuid);
        if ($existing !== null) {
            return $existing;
        }

        try {
            $sale = DB::transaction(fn (): Sale => $this->store($cashier, $clientUuid, $items, $payments));
        } catch (QueryException $e) {
            // Dua request dengan client_uuid sama masuk bersamaan: yang kalah membaca hasil yang menang.
            if (QueryErrors::isUniqueViolation($e, 'sales_client_uuid_unique')) {
                return $this->replay($cashier, $clientUuid) ?? throw $e;
            }

            throw $e;
        }

        return new SaleResult($this->loadDetail($sale), true);
    }

    /**
     * Daftar transaksi sesuai hak user: kasir hanya miliknya (default shift
     * aktifnya), supervisor/kepala toko gerainya, admin semua.
     *
     * @return LengthAwarePaginator<int, Sale>
     */
    public function paginate(User $user, ?int $shiftId, int $perPage): LengthAwarePaginator
    {
        if ($user->role === Role::Cashier) {
            // Tanpa shift aktif dan tanpa shift_id: daftar kosong (shift_id 0 tidak pernah ada).
            $shiftId ??= $this->shifts->findOpenForCashier($user->id)?->id ?? 0;

            return $this->sales->paginate(null, $user->id, $shiftId, $perPage);
        }

        return $this->sales->paginate($user->isAdmin() ? null : $user->outlet_id, null, $shiftId, $perPage);
    }

    public function loadDetail(Sale $sale): Sale
    {
        return $sale->load(['items', 'payments', 'outlet', 'cashier', 'voidedBy', 'voidApprover']);
    }

    private function replay(User $cashier, string $clientUuid): ?SaleResult
    {
        $sale = $this->sales->findByClientUuid($clientUuid);
        if ($sale === null) {
            return null;
        }

        if ($sale->cashier_id !== $cashier->id) {
            throw new ClientUuidConflictException;
        }

        return new SaleResult($this->loadDetail($sale), false);
    }

    /**
     * @param  list<SaleItemInput>  $items
     * @param  list<PaymentInput>  $payments
     */
    private function store(User $cashier, string $clientUuid, array $items, array $payments): Sale
    {
        $shift = $this->shifts->findOpenForCashier($cashier->id, lock: true)
            ?? throw new ShiftNotOpenException;
        $outlet = $shift->outlet;

        if ($shift->isStale()) {
            throw new ShiftStaleException;
        }

        $lines = $this->priceLines($this->mergeLines($items), $outlet->id);
        $discountTotal = array_sum(array_column($lines, 'discount_amount'));
        $grandTotal = array_sum(array_column($lines, 'line_total'));
        $subtotal = $grandTotal + $discountTotal;

        $paidTotal = array_sum(array_map(fn (PaymentInput $p): int => $p->amount, $payments));
        $cashTotal = array_sum(array_map(
            fn (PaymentInput $p): int => $p->method === PaymentMethod::Cash ? $p->amount : 0,
            $payments,
        ));

        if ($paidTotal < $grandTotal) {
            throw new PaymentInsufficientException(sprintf(
                'Pembayaran kurang. Total %s, dibayar %s.',
                self::rupiah($grandTotal),
                self::rupiah($paidTotal),
            ));
        }

        $change = $paidTotal - $grandTotal;
        if ($change > $cashTotal) {
            throw new NonCashOverpayException;
        }

        $businessDate = $outlet->businessDate();

        $sale = $this->sales->create([
            'receipt_no' => $this->receiptNumbers->next($outlet, $businessDate),
            'client_uuid' => $clientUuid,
            'outlet_id' => $outlet->id,
            'shift_id' => $shift->id,
            'cashier_id' => $cashier->id,
            'business_date' => $businessDate->toDateString(),
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'grand_total' => $grandTotal,
            'paid_total' => $paidTotal,
            'change_amount' => $change,
            'status' => SaleStatus::Completed,
        ]);

        $this->sales->createItems($sale, array_values($lines));
        $this->sales->createPayments($sale, array_map(fn (PaymentInput $p): array => [
            'method' => $p->method,
            'amount' => $p->amount,
            'reference_no' => $p->method === PaymentMethod::Cash ? null : $p->referenceNo,
        ], $payments));

        $costs = $this->stock->recordSale(
            $outlet->id,
            $sale->id,
            array_map(fn (array $line): int => $line['qty'], $lines),
        );
        $this->sales->setItemCosts($sale, $costs);

        $this->shifts->addExpectedCash($shift, $cashTotal - $change);

        $this->audit->record('sale.created', $sale, [
            'receipt_no' => $sale->receipt_no,
            'grand_total' => $grandTotal,
        ]);

        return $sale;
    }

    /**
     * Gabungkan baris dengan product_id sama (barang di-scan dua kali).
     *
     * @param  list<SaleItemInput>  $items
     * @return array<int, array{qty: int, barcode: ?string}> product_id => baris
     */
    private function mergeLines(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $line = $merged[$item->productId] ?? ['qty' => 0, 'barcode' => null];
            $line['qty'] += $item->qty;
            $line['barcode'] ??= $item->barcode;
            $merged[$item->productId] = $line;
        }

        return $merged;
    }

    /**
     * @param  array<int, array{qty: int, barcode: ?string}>  $merged
     * @return array<int, array<string, mixed>> product_id => baris sale_items
     */
    private function priceLines(array $merged, int $outletId): array
    {
        $lines = [];
        foreach ($merged as $productId => $line) {
            try {
                $sellable = $this->lookup->byProductId($productId, $outletId);
            } catch (ProductNotFoundException|ProductInactiveException|PriceNotSetException $e) {
                throw self::withProductId($e, $productId);
            }

            $barcode = $line['barcode'] !== null
                && $this->products->findBarcode($line['barcode'])?->product_id === $productId
                    ? $line['barcode']
                    : null;

            $discount = $sellable->discount * $line['qty'];

            $lines[$productId] = [
                'product_id' => $productId,
                'product_name' => $sellable->product->name,
                'barcode' => $barcode,
                'qty' => $line['qty'],
                'unit_price' => $sellable->price,
                'discount_amount' => $discount,
                'promo_id' => $discount > 0 ? $sellable->promo?->id : null,
                'line_total' => $sellable->price * $line['qty'] - $discount,
            ];
        }

        return $lines;
    }

    private static function withProductId(DomainException $e, int $productId): DomainException
    {
        $class = $e::class;

        return new $class("Produk #{$productId}: {$e->getMessage()}");
    }

    private static function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
