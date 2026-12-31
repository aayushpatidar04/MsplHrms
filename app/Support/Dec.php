<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Exact decimal arithmetic for money, scores and percentages. No floats. */
final class Dec
{
    public static function of(BigDecimal|string|int|null $value): BigDecimal
    {
        return $value instanceof BigDecimal ? $value : BigDecimal::of($value === null || $value === '' ? '0' : (string) $value);
    }

    public static function round(BigDecimal|string|int|null $value, int $scale = 2): string
    {
        return (string) self::of($value)->toScale($scale, RoundingMode::HalfUp);
    }

    public static function rupee(BigDecimal|string|int|null $value): string
    {
        return self::round(self::round($value, 0));
    }

    public static function ceilRupee(BigDecimal|string|int|null $value): string
    {
        return self::round(self::of($value)->toScale(0, RoundingMode::Ceiling));
    }

    public static function percent(BigDecimal|string|int|null $value, BigDecimal|string|int|null $percent): BigDecimal
    {
        return self::of($value)->multipliedBy(self::of($percent))->dividedBy(100, 8, RoundingMode::HalfUp);
    }

    public static function div(BigDecimal|string|int|null $a, BigDecimal|string|int|null $b, int $scale = 10): BigDecimal
    {
        return self::of($b)->isZero() ? BigDecimal::zero() : self::of($a)->dividedBy(self::of($b), $scale, RoundingMode::HalfUp);
    }

    public static function sum(iterable $values): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($values as $value) {
            $total = $total->plus(self::of($value));
        }

        return $total;
    }

    public static function min(BigDecimal|string|int|null $a, BigDecimal|string|int|null $b): BigDecimal
    {
        return self::of($a)->isLessThan(self::of($b)) ? self::of($a) : self::of($b);
    }

    public static function max(BigDecimal|string|int|null $a, BigDecimal|string|int|null $b): BigDecimal
    {
        return self::of($a)->isGreaterThan(self::of($b)) ? self::of($a) : self::of($b);
    }
}
