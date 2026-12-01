<?php

namespace App\Exceptions;

class SkuImmutableException extends DomainException
{
    public function __construct(string $message = 'SKU tidak bisa diubah setelah produk dibuat.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'SKU_IMMUTABLE';
    }

    public function status(): int
    {
        return 422;
    }
}
