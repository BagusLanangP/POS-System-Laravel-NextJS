<?php

namespace App\Exceptions;

class BarcodeTakenException extends DomainException
{
    public function __construct(string $message = 'Barcode sudah dipakai produk lain.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'BARCODE_TAKEN';
    }

    public function status(): int
    {
        return 422;
    }
}
