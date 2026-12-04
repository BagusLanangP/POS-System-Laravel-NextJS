<?php

namespace App\Exceptions;

class NonCashOverpayException extends DomainException
{
    public function __construct(string $message = 'Pembayaran QRIS/EDC tidak boleh melebihi total.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'NON_CASH_OVERPAY';
    }

    public function status(): int
    {
        return 422;
    }
}
