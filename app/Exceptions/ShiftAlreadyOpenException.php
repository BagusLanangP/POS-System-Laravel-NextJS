<?php

namespace App\Exceptions;

class ShiftAlreadyOpenException extends DomainException
{
    public function __construct(string $message = 'Anda masih punya shift yang terbuka. Tutup dulu sebelum membuka shift baru.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'SHIFT_ALREADY_OPEN';
    }

    public function status(): int
    {
        return 422;
    }
}
