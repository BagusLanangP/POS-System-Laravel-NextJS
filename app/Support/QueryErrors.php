<?php

namespace App\Support;

use Illuminate\Database\QueryException;

/**
 * Mengenali error PostgreSQL tertentu, supaya pelanggaran constraint akibat
 * race condition bisa diubah menjadi error domain, bukan error 500.
 */
final class QueryErrors
{
    private const UNIQUE_VIOLATION = '23505';

    private const FOREIGN_KEY_VIOLATION = '23503';

    private const EXCLUSION_VIOLATION = '23P01';

    public static function isUniqueViolation(QueryException $e, string $constraint): bool
    {
        return self::matches($e, self::UNIQUE_VIOLATION, $constraint);
    }

    public static function isExclusionViolation(QueryException $e, string $constraint): bool
    {
        return self::matches($e, self::EXCLUSION_VIOLATION, $constraint);
    }

    public static function isForeignKeyViolation(QueryException $e): bool
    {
        return ($e->errorInfo[0] ?? null) === self::FOREIGN_KEY_VIOLATION;
    }

    private static function matches(QueryException $e, string $sqlState, string $constraint): bool
    {
        return ($e->errorInfo[0] ?? null) === $sqlState
            && str_contains($e->getMessage(), $constraint);
    }
}
