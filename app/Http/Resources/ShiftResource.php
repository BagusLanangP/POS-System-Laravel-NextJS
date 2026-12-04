<?php

namespace App\Http\Resources;

use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shift kasir. expected_cash dan difference disembunyikan dari kasir selama
 * shift masih terbuka (hitung buta, ShiftPolicy::viewExpectedCash).
 *
 * @mixin Shift
 */
class ShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $showExpected = $request->user()?->can('viewExpectedCash', $this->resource) ?? false;

        return [
            'id' => $this->id,
            'outlet_id' => $this->outlet_id,
            'cashier' => [
                'id' => $this->cashier->id,
                'name' => $this->cashier->name,
            ],
            'opened_at' => $this->opened_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'opening_cash' => $this->opening_cash,
            'expected_cash' => $this->when($showExpected, $this->expected_cash),
            'counted_cash' => $this->counted_cash,
            'difference' => $this->when($showExpected, $this->difference),
            'status' => $this->status->value,
            'closing_note' => $this->closing_note,
            'stale' => $this->isStale(),
        ];
    }
}
