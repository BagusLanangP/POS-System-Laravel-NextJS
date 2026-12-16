<?php

namespace App\Exceptions;

class AuditPurgePinFailedException extends DomainException
{
    public function __construct(string $message = 'PIN owner salah.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'AUDIT_PURGE_PIN_FAILED';
    }

    public function status(): int
    {
        return 403;
    }
}
