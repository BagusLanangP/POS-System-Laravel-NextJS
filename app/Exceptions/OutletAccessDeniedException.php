<?php

namespace App\Exceptions;

class OutletAccessDeniedException extends DomainException
{
    public function __construct(string $message = 'Anda tidak punya akses ke gerai ini.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'OUTLET_ACCESS_DENIED';
    }

    public function status(): int
    {
        return 403;
    }
}
