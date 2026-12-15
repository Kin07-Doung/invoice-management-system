<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Small helpers for PostgreSQL-specific DDL used by migrations.
 */
final class Pg
{
    /** Add CHECK (column IN (...)) built from a backed enum's values. */
    public static function checkIn(string $table, string $column, array $values, bool $nullable = false): void
    {
        $list = implode(',', array_map(fn ($v) => "'".str_replace("'", "''", $v)."'", $values));
        $expr = "{$column} IN ({$list})";
        if ($nullable) {
            $expr = "{$column} IS NULL OR {$expr}";
        }
        self::check($table, "{$table}_{$column}_check", $expr);
    }

    /** Add an arbitrary CHECK constraint. */
    public static function check(string $table, string $name, string $expression): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }

    public static function gin(string $table, string $column): void
    {
        DB::statement("CREATE INDEX {$table}_{$column}_gin ON {$table} USING GIN ({$column})");
    }
}
