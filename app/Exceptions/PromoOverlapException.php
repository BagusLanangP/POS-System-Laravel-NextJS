<?php

namespace App\Exceptions;

class PromoOverlapException extends DomainException
{
    public function __construct(string $message = 'Sudah ada promo lain untuk barang ini di periode tersebut.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'PROMO_OVERLAP';
    }

    public function status(): int
    {
        return 409;
    }
}
