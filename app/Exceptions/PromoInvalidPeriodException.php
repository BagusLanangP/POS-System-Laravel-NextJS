<?php

namespace App\Exceptions;

class PromoInvalidPeriodException extends DomainException
{
    public function __construct(string $message = 'Waktu selesai harus setelah waktu mulai.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'PROMO_INVALID_PERIOD';
    }

    public function status(): int
    {
        return 422;
    }
}
