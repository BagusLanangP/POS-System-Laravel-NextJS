<?php

namespace App\Http\Requests\CartRemoval;

use App\DTOs\CartRemovalInput;
use App\Enums\CartCancelReason;
use App\Enums\CartRemovalKind;
use App\Enums\Role;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Kiriman dari layar kasir. Bisa berisi kejadian yang tertunda saat offline,
 * jadi shift-nya disebut eksplisit dan boleh sudah ditutup, asalkan milik
 * kasir ini sendiri.
 */
class StoreCartRemovalsRequest extends FormRequest
{
    public const MAX_EVENTS = 200;

    public function authorize(): bool
    {
        $shift = $this->shift();

        return $this->user()->role === Role::Cashier
            && ($shift === null || $shift->cashier_id === $this->user()->id);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $cancelled = CartRemovalKind::CartCancelled->value;

        return [
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'events' => ['required', 'array', 'min:1', 'max:'.self::MAX_EVENTS],
            'events.*.client_uuid' => ['required', 'uuid', 'distinct'],
            'events.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'events.*.qty' => ['required', 'integer', 'min:1', 'max:9999'],
            'events.*.kind' => ['required', Rule::enum(CartRemovalKind::class)],
            'events.*.occurred_at' => ['required', 'date'],
            'events.*.batch_uuid' => ["required_if:events.*.kind,{$cancelled}", "prohibited_unless:events.*.kind,{$cancelled}", 'nullable', 'uuid'],
            'events.*.reason' => ["prohibited_unless:events.*.kind,{$cancelled}", 'nullable', Rule::enum(CartCancelReason::class)],
        ];
    }

    public function shift(): ?Shift
    {
        $id = $this->input('shift_id');

        return is_numeric($id) ? Shift::query()->find((int) $id) : null;
    }

    /**
     * @return list<CartRemovalInput>
     */
    public function events(): array
    {
        return array_map(fn (array $row): CartRemovalInput => new CartRemovalInput(
            (string) $row['client_uuid'],
            (int) $row['product_id'],
            (int) $row['qty'],
            CartRemovalKind::from($row['kind']),
            CarbonImmutable::parse($row['occurred_at']),
            $row['batch_uuid'] ?? null,
            isset($row['reason']) ? CartCancelReason::from($row['reason']) : null,
        ), array_values($this->validated('events')));
    }
}
