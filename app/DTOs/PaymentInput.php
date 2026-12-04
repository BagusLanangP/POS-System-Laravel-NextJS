<?php

namespace App\DTOs;

use App\Enums\PaymentMethod;

final readonly class PaymentInput
{
    public function __construct(
        public PaymentMethod $method,
        public int $amount,
        public ?string $referenceNo = null,
    ) {}
}
