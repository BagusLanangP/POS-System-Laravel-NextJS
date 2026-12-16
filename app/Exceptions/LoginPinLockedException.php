<?php

namespace App\Exceptions;

class LoginPinLockedException extends DomainException
{
    public function __construct(string $message = 'Login PIN terkunci karena terlalu banyak percobaan. Coba lagi nanti.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'LOGIN_PIN_LOCKED';
    }

    public function status(): int
    {
        return 429;
    }
}
