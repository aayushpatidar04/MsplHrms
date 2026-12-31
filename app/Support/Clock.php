<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Timestamps are stored in UTC; business dates are always Indian (company) dates. */
final class Clock
{
    public static function tz(): string
    {
        return config('hrms.timezone');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    public static function month(): string
    {
        return self::now()->format('Y-m');
    }

    public static function local(mixed $utc): ?CarbonImmutable
    {
        return $utc ? CarbonImmutable::parse($utc, 'UTC')->setTimezone(self::tz()) : null;
    }

    public static function financialYear(string $date, int $startMonth = 4): int
    {
        $d = CarbonImmutable::parse($date);

        return $d->month >= $startMonth ? $d->year : $d->year - 1;
    }
}
