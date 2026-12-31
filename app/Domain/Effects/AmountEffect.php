<?php

namespace App\Domain\Effects;

use App\Models\LoanInstalment;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Dec;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** Requests routed by value: loans, advances, travel, incentives, adjustments, manpower, assets, offers. */
class AmountEffect extends SimpleEffect
{
    public function submitting(Model $s): array
    {
        $table = $s->getTable();
        $amount = $s->amount ?? $s->payable_amount ?? $s->estimated_cost ?? $s->budget_annual_ctc ?? $s->annual_ctc;
        if ($table === 'loans') {
            $type = $s->loanType;
            if ($type->max_amount !== null && Dec::of($s->amount)->isGreaterThan($type->max_amount)) {
                throw new BusinessRuleException("The maximum for $type->name is ₹$type->max_amount.", 'LOAN_LIMIT', 'amount');
            }
            if ($s->instalments < 1 || $s->instalments > $type->max_instalments) {
                throw new BusinessRuleException("Choose between 1 and $type->max_instalments instalments.", 'LOAN_INSTALMENTS', 'instalments');
            }
        }
        if (in_array($table, ['loans', 'expense_advances', 'payroll_adjustments'], true) && Dec::of($amount)->isLessThanOrEqualTo(0)) {
            throw new BusinessRuleException('The amount must be more than zero.', 'AMOUNT', 'amount');
        }

        return parent::submitting($s) + ['amount' => $amount];
    }

    public function approved(Model $s, WorkflowInstance $instance): void
    {
        if ($s->getTable() === 'manpower_requisitions') {
            $s->vacancies()->create(['branch_id' => $s->branch_id, 'department_id' => $s->department_id, 'designation_id' => $s->designation_id, 'title' => $s->designation->name, 'positions' => $s->positions, 'opened_on' => now()->toDateString(), 'target_date' => $s->required_by]);
        }
    }

    /** Equal instalments; flat interest; the last one absorbs rounding. */
    public static function schedule(Model $loan): void
    {
        $interest = Dec::round(Dec::percent($loan->amount, $loan->loanType->interest_percent)->multipliedBy(Dec::div($loan->instalments, 12)));
        $total = Dec::of($loan->amount)->plus($interest);
        $each = Dec::rupee(Dec::div($total, $loan->instalments));
        $month = CarbonImmutable::parse("$loan->start_month-01");
        for ($n = 1; $n <= $loan->instalments; $n++) {
            $amount = $n === $loan->instalments ? Dec::round($total->minus(Dec::of($each)->multipliedBy($loan->instalments - 1))) : $each;
            LoanInstalment::query()->create(['loan_id' => $loan->id, 'number' => $n, 'due_month' => $month->addMonths($n - 1)->format('Y-m'), 'amount' => $amount]);
        }
        $loan->forceFill(['interest_amount' => $interest, 'total_repayable' => Dec::round($total), 'outstanding' => Dec::round($total), 'disbursed_on' => now()->toDateString(), 'status' => 'active'])->save();
    }
}
