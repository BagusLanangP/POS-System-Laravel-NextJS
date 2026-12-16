<?php

namespace App\Exceptions;

class AuditExportTooLargeException extends DomainException
{
    public function __construct(string $message = 'Hasil terlalu banyak untuk satu unduhan. Persempit rentang tanggal atau filter.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'AUDIT_EXPORT_TOO_LARGE';
    }

    public function status(): int
    {
        return 422;
    }
}
