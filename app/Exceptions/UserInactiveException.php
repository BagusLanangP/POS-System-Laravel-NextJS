<?php

namespace App\Exceptions;

class UserInactiveException extends DomainException
{
    public function __construct(string $message = 'Akun ini sudah dinonaktifkan.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'USER_INACTIVE';
    }

    public function status(): int
    {
        return 403;
    }
}
