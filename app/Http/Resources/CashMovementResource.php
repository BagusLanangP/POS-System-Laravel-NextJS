<?php

namespace App\Http\Resources;

use App\Models\CashMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CashMovement
 */
class CashMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shift_id' => $this->shift_id,
            'direction' => $this->direction->value,
            'category' => ['id' => $this->category->id, 'name' => $this->category->name],
            'cashier' => $this->whenLoaded('cashier', fn () => $this->cashier->only(['id', 'name', 'username'])),
            'amount' => $this->amount,
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
        ];
    }
}
