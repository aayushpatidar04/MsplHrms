<?php

namespace App\Domain\Kpi;

use App\Support\Dec;
use Brick\Math\BigDecimal;

/**
 * Scoring rules carried over unchanged from the KPI software in use since 2023:
 *  - achieved = sum of APPROVED daily values; text entries are ignored except "n Outward / n Inward"
 *  - achievement % = achieved / target x 100, capped at 100
 *  - score = achieved / target x weightage, capped at the weightage
 *  - sheet rating comes from the total score through configurable bands; a zero target forces rating 0
 * "Lower is better" and average/latest aggregation are HRMS additions and only apply to parameters set that way.
 */
final class KpiScorer
{
    /** Leading number of a free-text target: "1,50,000" => 150000, "100%" => 100, "3 Times In Month" => 3, "As per plan" => null */
    public static function number(?string $text): ?BigDecimal
    {
        $clean = ltrim(str_replace(',', '', (string) $text));

        return preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)/', $clean, $m) ? BigDecimal::of(rtrim($m[0], '.')) : null;
    }

    /** A daily value counts only when the whole entry is numeric. */
    public static function entryNumber(?string $text): ?BigDecimal
    {
        $clean = trim(str_replace(',', '', (string) $text));

        return $clean !== '' && is_numeric($clean) && preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $clean) ? BigDecimal::of(rtrim($clean, '.')) : null;
    }

    /**
     * @param  list<string|null>  $approved  approved daily values in date order
     * @return array{achieved_value: string, achieved_text: ?string, achievement_percent: string, score: string}
     */
    public static function line(?string $target, string $weightage, array $approved, string $aggregation = 'sum', string $direction = 'higher_is_better'): array
    {
        $numbers = array_values(array_filter(array_map(self::entryNumber(...), $approved)));
        $total = match (true) {
            $numbers === [] => BigDecimal::zero(),
            $aggregation === 'average' => Dec::div(Dec::sum($numbers), count($numbers), 4),
            $aggregation === 'latest' => end($numbers),
            default => Dec::sum($numbers),
        };
        $goal = self::number($target);
        $text = null;
        if ($goal === null || $goal->isZero()) {
            if ($total->isZero()) {
                $moves = ['outward' => 0, 'inward' => 0];
                foreach ($approved as $value) {
                    preg_match_all('/(\d+)\s*(Outward|Inward)/i', (string) $value, $matches, PREG_SET_ORDER);
                    foreach ($matches as $m) {
                        $moves[strtolower($m[2])] += (int) $m[1];
                    }
                }
                $text = array_sum($moves) ? "{$moves['outward']} Outward {$moves['inward']} Inward" : null;
            }

            return ['achieved_value' => Dec::round($total, 4), 'achieved_text' => $text, 'achievement_percent' => '0.00', 'score' => '0.00'];
        }
        if ($direction === 'lower_is_better') {
            // Nothing reported yet scores nothing; at or under target scores in full.
            $ratio = $numbers === [] ? BigDecimal::zero() : ($total->isLessThanOrEqualTo($goal) ? BigDecimal::one() : Dec::div($goal, $total));
        } else {
            $ratio = Dec::div($total, $goal);
        }

        return [
            'achieved_value' => Dec::round($total, 4), 'achieved_text' => null,
            'achievement_percent' => Dec::round(Dec::min($ratio->multipliedBy(100), 100)),
            'score' => Dec::round(Dec::min($ratio->multipliedBy(Dec::of($weightage)), $weightage)),
        ];
    }

    /**
     * @param  list<array{target: ?string, score: string}>  $lines
     * @param  list<array{min_score: string, max_score: ?string, rating: string, payout_percent: string}>  $bands
     * @return array{total: string, rating: string, payout_percent: string}
     */
    public static function sheet(array $lines, array $bands, bool $zeroTargetGivesZero = true): array
    {
        $total = Dec::sum(array_column($lines, 'score'));
        $zeroTarget = $zeroTargetGivesZero && collect($lines)->contains(fn ($l) => self::entryNumber($l['target'])?->isZero() ?? false);
        $band = null;
        if (! $zeroTarget) {
            foreach ($bands as $candidate) {
                if ($total->isGreaterThanOrEqualTo($candidate['min_score']) && ($candidate['max_score'] === null || $total->isLessThan($candidate['max_score']))) {
                    $band = $candidate;
                    break;
                }
            }
        }

        return ['total' => Dec::round($total), 'rating' => Dec::round($band['rating'] ?? 0), 'payout_percent' => Dec::round($band['payout_percent'] ?? 0)];
    }
}
