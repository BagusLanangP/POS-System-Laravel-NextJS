<?php

namespace App\Exceptions;

class OutletInactiveException extends DomainException
{
    public function __construct(string $message = 'Gerai akun ini sudah dinonaktifkan.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'OUTLET_INACTIVE';
    }

    public function status(): int
    {
        return 403;
    }
}
