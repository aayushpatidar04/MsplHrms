<?php

namespace Tests\Unit;

use App\Domain\Incentives\IncentiveCalculator;
use App\Domain\Security\Totp;
use App\Support\Dec;
use PHPUnit\Framework\TestCase;

class IncentiveCalculatorTest extends TestCase
{
    private const SLABS = [['min_value' => '0', 'max_value' => '100000', 'rate_percent' => '1', 'fixed_amount' => null], ['min_value' => '100000', 'max_value' => '300000', 'rate_percent' => '2', 'fixed_amount' => null], ['min_value' => '300000', 'max_value' => null, 'rate_percent' => '3', 'fixed_amount' => '500']];

    public function test_flat_and_progressive(): void
    {
        $this->assertSame('4000.00', IncentiveCalculator::apply(Dec::of('200000'), self::SLABS, 'slab_flat')['amount']);
        $this->assertSame('3000.00', IncentiveCalculator::apply(Dec::of('200000'), self::SLABS, 'slab_progressive')['amount']);
        $this->assertSame('12500.00', IncentiveCalculator::apply(Dec::of('400000'), self::SLABS, 'slab_flat')['amount']);
        $this->assertSame('8500.00', IncentiveCalculator::apply(Dec::of('400000'), self::SLABS, 'slab_progressive')['amount']);
        $this->assertSame('2000.00', IncentiveCalculator::apply(Dec::of('100000'), self::SLABS, 'slab_flat')['amount'], 'A boundary value belongs to the upper slab.');
    }

    public function test_overlaps_and_gaps_are_reported(): void
    {
        $this->assertNull(IncentiveCalculator::slabProblem(self::SLABS));
        $this->assertStringContainsString('overlap', IncentiveCalculator::slabProblem([['min_value' => '0', 'max_value' => '10'], ['min_value' => '5', 'max_value' => null]]));
        $this->assertStringContainsString('Nothing', IncentiveCalculator::slabProblem([['min_value' => '0', 'max_value' => '10'], ['min_value' => '15', 'max_value' => null]]));
    }

    public function test_totp_matches_rfc_6238_vector(): void
    {
        // RFC 6238 appendix B, SHA-1, T = 59 and T = 1111111109, last six digits.
        $this->assertSame('287082', Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59));
        $this->assertSame('081804', Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1111111109));
    }

    public function test_money_is_exact(): void
    {
        $this->assertSame('0.30', Dec::round(Dec::sum(['0.1', '0.2'])));
        $this->assertSame('1.01', Dec::round('1.005'));
    }
}
