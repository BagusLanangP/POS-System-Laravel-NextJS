<?php

namespace App\Exceptions;

class SellingNotAllowedException extends DomainException
{
    public function __construct(string $message = 'Penjualan hanya bisa dilakukan dengan akun kasir.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'SELLING_NOT_ALLOWED';
    }

    public function status(): int
    {
        return 403;
    }
}
