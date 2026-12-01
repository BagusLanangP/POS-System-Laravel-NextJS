<?php

namespace App\Exceptions;

class CategoryCycleException extends DomainException
{
    public function __construct(string $message = 'Induk kategori tidak boleh membentuk lingkaran.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'CATEGORY_CYCLE';
    }

    public function status(): int
    {
        return 422;
    }
}
