<?php

namespace App\Exceptions;

class CashMovementAlreadyCancelledException extends DomainException
{
    public function __construct(string $message = 'Catatan kas ini sudah dibatalkan.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'CASH_MOVEMENT_ALREADY_CANCELLED';
    }

    public function status(): int
    {
        return 422;
    }
}
