<?php

namespace App\Exceptions;

class CategoryInUseException extends DomainException
{
    public function __construct(string $message = 'Kategori masih punya sub-kategori atau produk.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'CATEGORY_IN_USE';
    }

    public function status(): int
    {
        return 409;
    }
}
