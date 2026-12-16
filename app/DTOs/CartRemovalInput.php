<?php

namespace App\DTOs;

use App\Enums\CartCancelReason;
use App\Enums\CartRemovalKind;
use Carbon\CarbonImmutable;

/**
 * Satu kejadian pengurangan keranjang dari layar kasir. Harga tidak dikirim client.
 */
final readonly class CartRemovalInput
{
    public function __construct(
        public string $clientUuid,
        public int $productId,
        public int $qty,
        public CartRemovalKind $kind,
        public CarbonImmutable $occurredAt,
        public ?string $batchUuid = null,
        public ?CartCancelReason $reason = null,
    ) {}
}
