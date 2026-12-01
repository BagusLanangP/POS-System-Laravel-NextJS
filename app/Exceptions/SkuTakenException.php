<?php

namespace App\Exceptions;

class SkuTakenException extends DomainException
{
    public function __construct(string $message = 'SKU sudah dipakai produk lain.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'SKU_TAKEN';
    }

    public function status(): int
    {
        return 422;
    }
}
