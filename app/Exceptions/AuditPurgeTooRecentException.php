<?php

namespace App\Exceptions;

class AuditPurgeTooRecentException extends DomainException
{
    public function __construct(string $message = 'Batas pembersihan terlalu baru. Log hanya boleh dibersihkan setelah melewati umur minimal.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'AUDIT_PURGE_TOO_RECENT';
    }

    public function status(): int
    {
        return 422;
    }
}
