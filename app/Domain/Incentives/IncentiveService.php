<?php

namespace App\Domain\Incentives;

use App\Domain\Kpi\KpiService;
use App\Models\IncentivePayout;
use App\Models\IncentiveScheme;
use App\Models\IncentiveTarget;
use App\Models\IncentiveTransaction;
use App\Models\PayrollAdjustment;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class IncentiveService
{
    public function __construct(private KpiService $kpi) {}

    /** Calculates (or recalculates) every employee with transactions or a target in the month. */
    public function run(IncentiveScheme $scheme, string $month): int
    {
        if ($scheme->effective_from->format('Y-m') > $month || ($scheme->effective_to && $scheme->effective_to->format('Y-m') < $month)) {
            throw new BusinessRuleException('This scheme is not effective in the selected month.', 'SCHEME_DATES', 'month');
        }
        if ($scheme->basis !== 'fixed' && $problem = IncentiveCalculator::slabProblem($scheme->incentiveSlabs->map->only(['min_value', 'max_value'])->all())) {
            throw new BusinessRuleException($problem, 'SLABS');
        }
        $ids = IncentiveTransaction::query()->where(['incentive_scheme_id' => $scheme->id, 'month' => $month])->pluck('employee_id')
            ->merge(IncentiveTarget::query()->where(['incentive_scheme_id' => $scheme->id, 'month' => $month])->pluck('employee_id'))->unique();
        $count = 0;
        foreach ($ids as $employeeId) {
            $count += DB::transaction(function () use ($scheme, $month, $employeeId) {
                $payout = IncentivePayout::query()->lockForUpdate()->firstOrNew(['employee_id' => $employeeId, 'incentive_scheme_id' => $scheme->id, 'month' => $month]);
                if ($payout->exists && ! in_array($payout->status, ['draft', 'returned', 'rejected'], true)) {
                    return 0;
                }
                $payout->fill($this->calculate($scheme, $employeeId, $month, $payout->advance_paid ?? '0') + ['status' => 'draft'])->save();

                return 1;
            });
        }

        return $count;
    }

    public function calculate(IncentiveScheme $scheme, int $employeeId, string $month, string $advance = '0'): array
    {
        $transactions = IncentiveTransaction::query()->where(['employee_id' => $employeeId, 'incentive_scheme_id' => $scheme->id, 'month' => $month])->orderBy('id')->get();
        $target = Dec::of(IncentiveTarget::query()->where(['employee_id' => $employeeId, 'incentive_scheme_id' => $scheme->id, 'month' => $month])->value('target'));
        $value = $achieved = $held = BigDecimal::zero();
        $sources = [];
        foreach ($transactions as $t) {
            $amount = Dec::of($scheme->basis === 'gross_margin' ? $t->gross_margin : $t->revenue);
            $achieved = $achieved->plus($amount);
            $collected = Dec::div(Dec::of($t->collected)->multipliedBy(100), $t->revenue);
            $eligible = ! $scheme->collection_required || $collected->isGreaterThanOrEqualTo($scheme->collection_percent);
            $eligible ? $value = $value->plus($amount) : $held = $held->plus($amount);
            $sources[] = ['reference' => $t->reference, 'customer' => $t->customer, 'amount' => Dec::round($amount), 'collected_percent' => Dec::round($collected), 'eligible' => $eligible];
        }
        $achievement = Dec::round(Dec::div($achieved->multipliedBy(100), $target));
        $kpi = $this->kpi->payoutPercent($employeeId, $month)['score'] ?? null;
        $reason = match (true) {
            Dec::of($scheme->min_target_percent)->isPositive() && Dec::of($achievement)->isLessThan($scheme->min_target_percent) => "Achieved $achievement% of target; the scheme needs {$scheme->min_target_percent}%",
            Dec::of($scheme->min_kpi_score)->isPositive() && ($kpi === null || Dec::of($kpi)->isLessThan($scheme->min_kpi_score)) => 'KPI score '.($kpi ?? 'not approved')." is below the required {$scheme->min_kpi_score}",
            default => null,
        };
        $result = $scheme->basis === 'fixed'
            ? ['amount' => Dec::round($scheme->fixed_amount), 'steps' => []]
            : IncentiveCalculator::apply($value, $scheme->incentiveSlabs->map->only(['min_value', 'max_value', 'rate_percent', 'fixed_amount'])->all(), $scheme->calculation);
        $amount = $reason ? BigDecimal::zero() : Dec::of($result['amount']);
        if ($scheme->max_payout !== null) {
            $amount = Dec::min($amount, $scheme->max_payout);
        }

        return [
            'eligible_value' => Dec::round($value), 'target' => Dec::round($target), 'achievement_percent' => $achievement, 'calculated_amount' => Dec::round($amount),
            'payable_amount' => Dec::round(Dec::max($amount->minus($advance), 0)), 'ineligible_reason' => $reason,
            'breakdown' => ['transactions' => $sources, 'held_for_collection' => Dec::round($held), 'slabs' => $result['steps'], 'kpi_score' => $kpi, 'advance_adjusted' => Dec::round($advance), 'cap' => $scheme->max_payout],
        ];
    }

    /** Takes back incentive already paid (for example a bounced collection) through next month's payroll. */
    public function recover(IncentivePayout $payout, string $amount): void
    {
        if (Dec::of($amount)->isLessThanOrEqualTo(0) || Dec::of($amount)->plus($payout->recovered)->isGreaterThan($payout->paid_amount)) {
            throw new BusinessRuleException('Recovery cannot exceed the incentive already paid.', 'RECOVERY_LIMIT', 'amount');
        }
        DB::transaction(function () use ($payout, $amount) {
            $payout->update(['recovered' => Dec::round(Dec::of($payout->recovered)->plus($amount))]);
            PayrollAdjustment::query()->create(['employee_id' => $payout->employee_id, 'month' => Clock::month(), 'component_code' => 'INC_RECOVERY', 'name' => 'Incentive recovery', 'type' => 'deduction', 'amount' => $amount, 'reason' => "Recovery of $payout->month incentive", 'status' => 'approved', 'source_type' => 'incentive_payouts', 'source_id' => $payout->id]);
        });
    }
}
