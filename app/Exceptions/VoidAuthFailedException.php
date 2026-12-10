<?php

namespace App\Exceptions;

class VoidAuthFailedException extends DomainException
{
    public function __construct(string $message = 'Otorisasi supervisor gagal.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'VOID_AUTH_FAILED';
    }

    public function status(): int
    {
        return 422;
    }
}
