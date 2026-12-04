<?php

namespace App\Exceptions;

class PaymentInsufficientException extends DomainException
{
    public function __construct(string $message = 'Pembayaran kurang.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'PAYMENT_INSUFFICIENT';
    }

    public function status(): int
    {
        return 422;
    }
}
