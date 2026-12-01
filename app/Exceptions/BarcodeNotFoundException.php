<?php

namespace App\Exceptions;

class BarcodeNotFoundException extends DomainException
{
    public function __construct(string $message = 'Barcode tidak terdaftar.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'BARCODE_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
