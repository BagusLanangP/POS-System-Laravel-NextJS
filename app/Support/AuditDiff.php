<?php

namespace App\Support;

use BackedEnum;

/**
 * Bentuk payload `old`/`new` yang hanya memuat field yang berubah.
 */
final class AuditDiff
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  list<string>  $fields
     * @return array{old: array<string, mixed>, new: array<string, mixed>}|null null bila tidak ada yang berubah
     */
    public static function between(array $before, array $after, array $fields): ?array
    {
        $old = [];
        $new = [];

        foreach ($fields as $field) {
            $was = self::scalar($before[$field] ?? null);
            $now = self::scalar($after[$field] ?? null);

            if ($was !== $now) {
                $old[$field] = $was;
                $new[$field] = $now;
            }
        }

        return $old === [] ? null : ['old' => $old, 'new' => $new];
    }

    private static function scalar(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
