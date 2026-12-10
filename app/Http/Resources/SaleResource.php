<?php

namespace App\Http\Resources;

use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data transaksi untuk struk dan cetak ulang. Modal (unit_cost) tidak pernah
 * ikut. items dan payments hanya ada kalau relasinya dimuat; muat outlet
 * dan cashier lebih dulu (dan voidedBy/voidApprover untuk sale voided).
 *
 * @mixin Sale
 */
class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_no' => $this->receipt_no,
            'business_date' => $this->business_date->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'status' => $this->status->value,
            'void' => $this->status === SaleStatus::Voided ? [
                'voided_at' => $this->voided_at?->toIso8601String(),
                'reason' => $this->void_reason,
                'voided_by' => ['id' => $this->voidedBy->id, 'name' => $this->voidedBy->name],
                'approved_by' => ['id' => $this->voidApprover->id, 'name' => $this->voidApprover->name],
            ] : null,
            'shift_id' => $this->shift_id,
            'outlet' => [
                'code' => $this->outlet->code,
                'name' => $this->outlet->name,
                'address' => $this->outlet->address,
                'phone' => $this->outlet->phone,
                'timezone' => $this->outlet->timezone,
            ],
            'cashier' => [
                'id' => $this->cashier->id,
                'name' => $this->cashier->name,
            ],
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (SaleItem $item): array => [
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'barcode' => $item->barcode,
                'qty' => $item->qty,
                'unit_price' => $item->unit_price,
                'discount_amount' => $item->discount_amount,
                'line_total' => $item->line_total,
            ])->values()->all()),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'grand_total' => $this->grand_total,
            'paid_total' => $this->paid_total,
            'change_amount' => $this->change_amount,
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn (SalePayment $payment): array => [
                'method' => $payment->method->value,
                'amount' => $payment->amount,
                'reference_no' => $payment->reference_no,
            ])->values()->all()),
        ];
    }
}
