<?php

namespace App\Exceptions;

class VoidPinLockedException extends DomainException
{
    public function __construct(string $message = 'PIN supervisor terkunci karena terlalu banyak percobaan. Coba lagi nanti.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'VOID_PIN_LOCKED';
    }

    public function status(): int
    {
        return 429;
    }
}
