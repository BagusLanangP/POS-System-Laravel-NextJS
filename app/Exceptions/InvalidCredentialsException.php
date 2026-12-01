<?php

namespace App\Exceptions;

class InvalidCredentialsException extends DomainException
{
    public function __construct(string $message = 'Username atau password salah.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'INVALID_CREDENTIALS';
    }

    public function status(): int
    {
        return 401;
    }
}
