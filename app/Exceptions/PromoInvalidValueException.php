<?php

namespace App\Exceptions;

class PromoInvalidValueException extends DomainException
{
    public function __construct(string $message = 'Nilai diskon tidak valid.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'PROMO_INVALID_VALUE';
    }

    public function status(): int
    {
        return 422;
    }
}
