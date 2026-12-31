<?php

namespace Tests\Unit;

use App\Domain\Kpi\KpiScorer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KpiScorerTest extends TestCase
{
    private const BANDS = [['min_score' => '95', 'max_score' => null, 'rating' => '5', 'payout_percent' => '100'], ['min_score' => '90', 'max_score' => '95', 'rating' => '4.49', 'payout_percent' => '90'], ['min_score' => '80', 'max_score' => '90', 'rating' => '3.99', 'payout_percent' => '75'],
        ['min_score' => '70', 'max_score' => '80', 'rating' => '2.99', 'payout_percent' => '50'], ['min_score' => '50', 'max_score' => '70', 'rating' => '1.99', 'payout_percent' => '0'], ['min_score' => '0', 'max_score' => '50', 'rating' => '0', 'payout_percent' => '0']];

    /** The formula exactly as written in the old HomeController::update_record. */
    private static function original(string $target, string $weightage, array $approved): array
    {
        $total = 0;
        $goal = (float) str_replace([','], '', $target);
        foreach ($approved as $value) {
            $value = str_replace(',', '', $value);
            if (is_numeric($value)) {
                $total += (float) $value;
            }
        }
        if ($goal == 0) {
            return ['0.00', '0.00'];
        }

        return [number_format(min($total / $goal * 100, 100), 2, '.', ''), number_format(min($total / $goal * $weightage, $weightage), 2, '.', '')];
    }

    public function test_matches_the_original_kpi_software_on_thousands_of_random_sheets(): void
    {
        mt_srand(2026);
        $different = 0;
        for ($i = 0; $i < 5000; $i++) {
            $target = [number_format(mt_rand(1, 5000000)), (string) mt_rand(1, 40), mt_rand(1, 99).'%', mt_rand(1, 9).' Times In Month', 'As per plan', '0', mt_rand(1, 900) / 10][mt_rand(0, 6)];
            $weight = (string) [5, 10, 15, 20, 25, 40, 45][mt_rand(0, 6)];
            $values = array_map(fn () => [(string) mt_rand(0, 60), number_format(mt_rand(1000, 900000)), 'Yes', 'done', (string) (mt_rand(1, 999) / 100), '-'][mt_rand(0, 5)], range(1, mt_rand(1, 22)));
            [$percent, $score] = self::original((string) $target, $weight, $values);
            $new = KpiScorer::line((string) $target, $weight, $values);
            // Exact decimals may round a half-paisa differently from floating point: allow 0.01, and count it.
            $this->assertEqualsWithDelta((float) $percent, (float) $new['achievement_percent'], 0.0101, "target $target");
            $this->assertEqualsWithDelta((float) $score, (float) $new['score'], 0.0101, "target $target");
            $different += $score === $new['score'] ? 0 : 1;
        }
        $this->assertLessThan(10, $different);
    }

    #[DataProvider('ratings')]
    public function test_rating_bands(string $score, string $rating): void
    {
        $this->assertSame($rating, KpiScorer::sheet([['target' => '10', 'score' => $score]], self::BANDS)['rating']);
    }

    public static function ratings(): array
    {
        return [['0', '0.00'], ['49.99', '0.00'], ['50', '1.99'], ['69.99', '1.99'], ['70', '2.99'], ['80', '3.99'], ['89.99', '3.99'], ['90', '4.49'], ['94.99', '4.49'], ['95', '5.00'], ['100', '5.00']];
    }

    public function test_zero_target_forces_zero_rating_but_text_target_does_not(): void
    {
        $this->assertSame('0.00', KpiScorer::sheet([['target' => '0', 'score' => '0'], ['target' => '5', 'score' => '95']], self::BANDS)['rating']);
        $this->assertSame('5.00', KpiScorer::sheet([['target' => 'As per plan', 'score' => '0'], ['target' => '5', 'score' => '95']], self::BANDS)['rating']);
    }

    public function test_outward_inward_text(): void
    {
        $this->assertSame('7 Outward 3 Inward', KpiScorer::line('As per order', '20', ['5 Outward 3 Inward', '2 outward'])['achieved_text']);
    }

    public function test_lower_is_better_and_average(): void
    {
        $this->assertSame('20.00', KpiScorer::line('48', '20', ['40', '44'], 'average', 'lower_is_better')['score']);
        $this->assertSame('10.00', KpiScorer::line('48', '20', ['96'], 'average', 'lower_is_better')['score']);
        $this->assertSame('0.00', KpiScorer::line('48', '20', [], 'average', 'lower_is_better')['score']);
    }
}
