<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Business time zone helpers. Storage is UTC; business dates and cut-offs are Asia/Phnom_Penh.
 */
final class BusinessTime
{
    public static function tz(): string
    {
        return config('app.business_timezone', 'Asia/Phnom_Penh');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    public static function local(DateTimeInterface|string $t): CarbonImmutable
    {
        return CarbonImmutable::parse($t)->setTimezone(self::tz());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    /** Format a stored timestamp for API output in business time (ISO 8601 with +07:00). */
    public static function iso(?DateTimeInterface $t): ?string
    {
        return $t ? CarbonImmutable::instance($t)->setTimezone(self::tz())->toIso8601String() : null;
    }

    public static function date(DateTimeInterface|string $d): CarbonImmutable
    {
        return CarbonImmutable::parse($d instanceof DateTimeInterface ? $d->format('Y-m-d') : $d, self::tz())->startOfDay();
    }
}
