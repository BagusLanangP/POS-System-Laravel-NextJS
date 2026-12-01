<?php

namespace App\Exceptions;

class PriceNotSetException extends DomainException
{
    public function __construct(string $message = 'Produk belum punya harga di gerai ini.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'PRICE_NOT_SET';
    }

    public function status(): int
    {
        return 422;
    }
}
