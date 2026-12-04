<?php

namespace App\Exceptions;

class ShiftNotOpenException extends DomainException
{
    public function __construct(string $message = 'Shift tidak sedang terbuka.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'SHIFT_NOT_OPEN';
    }

    public function status(): int
    {
        return 422;
    }
}
