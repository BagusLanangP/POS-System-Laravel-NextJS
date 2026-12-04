<?php

namespace App\Exceptions;

class ClientUuidConflictException extends DomainException
{
    public function __construct(string $message = 'Kode transaksi ini sudah dipakai kasir lain.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'CLIENT_UUID_CONFLICT';
    }

    public function status(): int
    {
        return 422;
    }
}
