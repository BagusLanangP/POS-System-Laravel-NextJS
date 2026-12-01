<?php

namespace App\Exceptions;

class ProductNotFoundException extends DomainException
{
    public function __construct(string $message = 'Produk tidak ditemukan.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'PRODUCT_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
