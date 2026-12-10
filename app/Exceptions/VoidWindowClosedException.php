<?php

namespace App\Exceptions;

class VoidWindowClosedException extends DomainException
{
    public function __construct(string $message = 'Void hanya untuk transaksi di shift yang masih terbuka pada hari yang sama.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'VOID_WINDOW_CLOSED';
    }

    public function status(): int
    {
        return 422;
    }
}
