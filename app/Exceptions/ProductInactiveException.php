<?php

namespace App\Exceptions;

class ProductInactiveException extends DomainException
{
    public function __construct(string $message = 'Produk sudah dinonaktifkan.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'PRODUCT_INACTIVE';
    }

    public function status(): int
    {
        return 422;
    }
}
