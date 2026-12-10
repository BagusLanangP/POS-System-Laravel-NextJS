<?php

namespace App\Exceptions;

class SaleAlreadyVoidedException extends DomainException
{
    public function __construct(string $message = 'Transaksi ini sudah dibatalkan.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'SALE_ALREADY_VOIDED';
    }

    public function status(): int
    {
        return 409;
    }
}
