<?php

namespace App\Domain\Incentives;

use App\Support\Dec;
use Brick\Math\BigDecimal;

/** Pure slab arithmetic. */
final class IncentiveCalculator
{
    /**
     * slab_flat: the slab containing the value applies to the whole value.
     * slab_progressive: each slab applies only to the part of the value inside it.
     *
     * @param  list<array{min_value: string, max_value: ?string, rate_percent: ?string, fixed_amount: ?string}>  $slabs
     * @return array{amount: string, steps: list<array>}
     */
    public static function apply(BigDecimal $value, array $slabs, string $mode): array
    {
        usort($slabs, fn ($a, $b) => Dec::of($a['min_value'])->compareTo($b['min_value']));
        $amount = BigDecimal::zero();
        $steps = [];
        foreach ($slabs as $slab) {
            if ($value->isLessThan($slab['min_value'])) {
                break;
            }
            $inside = $slab['max_value'] === null || $value->isLessThan($slab['max_value']);
            if ($mode === 'slab_flat' && ! $inside) {
                continue;
            }
            $base = $mode === 'slab_flat' ? $value : ($slab['max_value'] === null ? $value : Dec::min($value, $slab['max_value']))->minus($slab['min_value']);
            $part = Dec::percent($base, $slab['rate_percent'] ?? 0)->plus($slab['fixed_amount'] ?? 0);
            $amount = $amount->plus($part);
            $steps[] = ['from' => $slab['min_value'], 'to' => $slab['max_value'], 'on' => Dec::round($base), 'rate_percent' => $slab['rate_percent'], 'fixed' => $slab['fixed_amount'], 'amount' => Dec::round($part)];
        }

        return ['amount' => Dec::round($amount), 'steps' => $steps];
    }

    /** @param list<array{min_value: string, max_value: ?string}> $slabs */
    public static function slabProblem(array $slabs, string $min = 'min_value', string $max = 'max_value'): ?string
    {
        usort($slabs, fn ($a, $b) => Dec::of($a[$min])->compareTo($b[$min]));
        foreach ($slabs as $i => $slab) {
            if ($slab[$max] !== null && Dec::of($slab[$max])->isLessThanOrEqualTo($slab[$min])) {
                return "Slab starting at {$slab[$min]} ends before it starts.";
            }
            $next = $slabs[$i + 1] ?? null;
            if ($next && ($slab[$max] === null || Dec::of($slab[$max])->isGreaterThan($next[$min]))) {
                return "Slabs starting at {$slab[$min]} and {$next[$min]} overlap.";
            }
            if ($next && Dec::of($slab[$max])->isLessThan($next[$min])) {
                return "Nothing is defined between {$slab[$max]} and {$next[$min]}.";
            }
        }

        return null;
    }
}
