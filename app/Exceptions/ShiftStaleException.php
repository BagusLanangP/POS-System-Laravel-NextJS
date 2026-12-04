<?php

namespace App\Exceptions;

class ShiftStaleException extends DomainException
{
    public function __construct(string $message = 'Shift ini dibuka di hari sebelumnya. Tutup shift dulu, lalu buka shift baru.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'SHIFT_STALE';
    }

    public function status(): int
    {
        return 422;
    }
}
