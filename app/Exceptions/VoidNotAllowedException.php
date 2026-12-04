<?php

namespace App\Exceptions;

class VoidNotAllowedException extends DomainException
{
    public function __construct(string $message = 'Hanya kasir yang membuat transaksi ini yang bisa membatalkannya.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'VOID_NOT_ALLOWED';
    }

    public function status(): int
    {
        return 403;
    }
}
