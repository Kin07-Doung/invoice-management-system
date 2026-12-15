<?php

namespace App\Enums\Concerns;

/**
 * Helpers shared by every backed enum (used for CHECK constraints, validation rules and API options).
 */
trait EnumValues
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }

    /** SQL list for CHECK constraints: 'A','B','C' */
    public static function sqlList(): string
    {
        return implode(',', array_map(fn ($v) => "'".$v."'", self::values()));
    }

    /** @param list<self> $cases */
    public static function valuesOf(array $cases): array
    {
        return array_map(fn (self $c) => $c->value, $cases);
    }

    /** @param list<self> $cases */
    public static function sqlListOf(array $cases): string
    {
        return implode(',', array_map(fn (self $c) => "'".$c->value."'", $cases));
    }
}
