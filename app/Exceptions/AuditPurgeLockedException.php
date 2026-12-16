<?php

namespace App\Exceptions;

class AuditPurgeLockedException extends DomainException
{
    public function __construct(string $message = 'PIN terkunci karena terlalu banyak percobaan. Coba lagi nanti.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'AUDIT_PURGE_LOCKED';
    }

    public function status(): int
    {
        return 429;
    }
}
