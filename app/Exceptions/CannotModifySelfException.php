<?php

namespace App\Exceptions;

class CannotModifySelfException extends DomainException
{
    public function __construct(string $message = 'Admin tidak bisa menonaktifkan atau menurunkan role akunnya sendiri.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'CANNOT_MODIFY_SELF';
    }

    public function status(): int
    {
        return 422;
    }
}
