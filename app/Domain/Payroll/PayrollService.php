<?php

namespace App\Domain\Payroll;

use App\Contracts\WorkflowEffect;
use App\Domain\Attendance\AttendanceService;
use App\Domain\Kpi\KpiService;
use App\Domain\Notifications\Outbox;
use App\Models\AssetRecovery;
use App\Models\AttendanceDay;
use App\Models\AttendancePeriod;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\EmployeeStatutoryDetail;
use App\Models\IncentivePayout;
use App\Models\Loan;
use App\Models\LoanInstalment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use App\Support\Setting;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PayrollService implements WorkflowEffect
{
    public function __construct(private Statutory $statutory, private KpiService $kpi, private AttendanceService $attendance, private Outbox $outbox) {}

    public function open(int $companyId, string $month): PayrollPeriod
    {
        $start = CarbonImmutable::parse("$month-01");

        return PayrollPeriod::query()->firstOrCreate(['company_id' => $companyId, 'month' => $month], [
            'start_date' => $start->toDateString(), 'end_date' => $start->endOfMonth()->toDateString(),
            'attendance_cutoff' => $start->endOfMonth()->toDateString(), 'pay_date' => $start->addMonth()->day((int) Setting::get('payroll.pay_day', $companyId))->toDateString(),
        ])->refresh();
    }

    /** @return list<string> problems that stop calculation or approval */
    public function blockers(PayrollPeriod $period): array
    {
        $problems = [];
        if (Setting::get('payroll.require_attendance_lock', $period->company_id) && ! AttendancePeriod::query()->where(['company_id' => $period->company_id, 'month' => $period->month])->whereNotNull('locked_at')->exists()) {
            $problems[] = "Attendance for $period->month is not locked.";
        }

        return $problems;
    }

    /** @return array{calculated: int, skipped: list<string>} */
    public function calculate(PayrollPeriod $period, User $user): array
    {
        if (! in_array($period->status, ['open', 'calculated', 'verified', 'returned', 'rejected'], true)) {
            throw new BusinessRuleException('Payroll for this month is already approved or awaiting approval.', 'PAYROLL_FINAL');
        }
        if ($problems = $this->blockers($period)) {
            throw new BusinessRuleException(implode(' ', $problems), 'PAYROLL_BLOCKED');
        }
        $skipped = [];
        $count = 0;
        $employees = Employee::query()->with(['branch', 'user'])->where('company_id', $period->company_id)
            ->whereNotIn('status', ['draft', 'pre_joining'])
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhere('joining_date', '<=', $period->end_date))
            ->where(fn ($q) => $q->whereNull('last_working_day')->orWhere('last_working_day', '>=', $period->start_date))->get();
        DB::transaction(function () use ($period, $user, $employees, &$skipped, &$count) {
            PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            PayslipLine::query()->whereIn('payslip_id', $period->payslips()->select('id'))->delete();
            $period->payslips()->where('status', 'draft')->toBase()->delete();
            foreach ($employees as $employee) {
                if (in_array($employee->status, ['resigned', 'terminated', 'retired'], true) && ! $employee->last_working_day) {
                    continue;
                }
                $salary = $this->salaryOn($employee->id, $period->end_date->toDateString());
                if (! $salary) {
                    $skipped[] = $employee->label().': no salary structure';

                    continue;
                }
                $this->save($period, $employee, $this->compute($employee, $salary, $period->month));
                $count++;
            }
            $period->update(['status' => 'calculated', 'calculated_by' => $user->id, 'verified_by' => null, 'approved_by' => null]);
        });
        AuditLog::record('payroll.calculated', 'payroll_periods', $period->id, [], ['employees' => $count, 'skipped' => count($skipped)], 'payroll');

        return ['calculated' => $count, 'skipped' => $skipped];
    }

    public function salaryOn(int $employeeId, string $date): ?EmployeeSalary
    {
        return EmployeeSalary::query()->with('items.salaryComponent')->where('employee_id', $employeeId)->where('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))->orderByDesc('effective_from')->first();
    }

    /** One employee, one month. Every line keeps the inputs it was derived from. */
    public function compute(Employee $employee, EmployeeSalary $salary, string $month): array
    {
        $end = CarbonImmutable::parse("$month-01")->endOfMonth();
        $date = $end->toDateString();
        $state = $employee->branch->state;
        $calendar = $end->day;
        $basis = (string) Setting::get('payroll.salary_days_basis', $employee->company_id);
        $denominator = $basis === 'calendar' ? $calendar : (int) $basis;
        $days = $this->payableDays($employee, $month);
        $ratio = Dec::min(Dec::div(Dec::of($denominator)->minus(Dec::of($calendar)->minus($days['payable'])), $denominator), 1);
        $ratio = Dec::max($ratio, 0);

        $lines = [];
        $add = function (string $code, string $name, string $type, BigDecimal|string $amount, array $basis = [], int $seq = 500) use (&$lines) {
            if (! Dec::of($amount)->isZero()) {
                $lines[] = ['component_code' => $code, 'name' => $name, 'type' => $type, 'amount' => Dec::round($amount), 'basis' => $basis, 'sequence' => $seq];
            }
        };
        $wage = $fullWage = $fullGross = $gross = $taxable = $variableBase = BigDecimal::zero();
        foreach ($salary->items->sortBy('salaryComponent.sequence') as $item) {
            $c = $item->salaryComponent;
            if ($c->type !== 'earning') {
                continue;
            }
            if ($c->calculation === 'variable') {
                $variableBase = $variableBase->plus($item->amount);

                continue;
            }
            $amount = $c->prorate ? Dec::round(Dec::of($item->amount)->multipliedBy($ratio)) : Dec::round($item->amount);
            $add($c->code, $c->name, 'earning', $amount, ['monthly' => $item->amount, 'payable_days' => $days['payable'], 'of_days' => $denominator], $c->sequence);
            $gross = $gross->plus($amount);
            $fullGross = $fullGross->plus($item->amount);
            $c->is_taxable && $taxable = $taxable->plus($amount);
            if ($c->is_wage) {
                $wage = $wage->plus($amount);
                $fullWage = $fullWage->plus($item->amount);
            }
        }
        $regularGross = $gross;
        $regularTaxable = $taxable;

        // KPI rating -> variable pay. Only sheets the manager has approved pay out.
        $scheme = null;
        if ($variableBase->isPositive() && $payout = $this->kpi->payoutPercent($employee->id, $month)) {
            $amount = Dec::rupee(Dec::percent($variableBase, $payout['percent']));
            $add('KPI_PAYOUT', 'KPI performance pay', 'earning', $amount, ['base' => Dec::round($variableBase), 'payout_percent' => $payout['percent'], 'kpi_score' => $payout['score'], 'kpi_sheets' => $payout['sheets']], 60);
            $gross = $gross->plus($amount);
            $taxable = $taxable->plus($amount);
        }
        foreach (IncentivePayout::query()->with('incentiveScheme')->where('employee_id', $employee->id)->where('month', $month)->where('status', 'approved')->get() as $payout) {
            $due = Dec::max(Dec::of($payout->payable_amount)->minus($payout->paid_amount), 0);
            $add('INCENTIVE', $payout->incentiveScheme->name, 'earning', $due, ['incentive_payout_id' => $payout->id], 70);
            $gross = $gross->plus(Dec::round($due));
            $taxable = $taxable->plus(Dec::round($due));
        }
        if ($days['overtime_minutes'] > 0) {
            $hours = Dec::div($days['overtime_minutes'], 60, 4);
            $rate = Dec::div($fullWage, $denominator * (int) Setting::get('payroll.overtime_hours_per_day', $employee->company_id));
            $multiplier = (string) Setting::get('payroll.overtime_multiplier', $employee->company_id);
            $amount = Dec::round($hours->multipliedBy($rate)->multipliedBy($multiplier));
            $add('OVERTIME', 'Overtime', 'earning', $amount, ['hours' => (string) $hours, 'hourly_rate' => Dec::round($rate), 'multiplier' => $multiplier], 80);
            $gross = $gross->plus($amount);
            $taxable = $taxable->plus($amount);
        }
        if (Dec::of($days['shift_allowance'])->isPositive()) {
            $add('SHIFT_ALLOWANCE', 'Shift allowance', 'earning', $days['shift_allowance'], ['shifts_worked' => $days['allowance_days']], 82);
            $gross = $gross->plus($days['shift_allowance']);
            $taxable = $taxable->plus($days['shift_allowance']);
        }
        $adjustments = PayrollAdjustment::query()->where('employee_id', $employee->id)->where('month', $month)->where('status', 'approved')->whereNull('applied_payslip_id')->get();
        foreach ($adjustments as $adjustment) {
            $add($adjustment->component_code, $adjustment->name, $adjustment->type, $adjustment->amount, ['adjustment_id' => $adjustment->id, 'reason' => $adjustment->reason], $adjustment->type === 'earning' ? 90 : 290);
            if ($adjustment->type === 'earning') {
                $gross = $gross->plus($adjustment->amount);
                $taxable = $taxable->plus($adjustment->amount);
            }
        }

        // Statutory
        $st = EmployeeStatutoryDetail::query()->where('employee_id', $employee->id)->first();
        $statWages = $this->statutory->wages($wage, $regularGross, $date);
        $fullStatWages = $this->statutory->wages($fullWage, $fullGross, $date);
        if ($st?->pf_applicable) {
            $pf = $this->statutory->pf($statWages, $date, $st->pf_on_full_wages);
            $add('PF', 'Provident fund', 'deduction', $pf['employee'], ['pf_wages' => $pf['base']], 200);
            $add('PF_ER', 'Employer PF', 'employer', $pf['epf'], ['pf_wages' => $pf['base']], 300);
            $add('EPS_ER', 'Employer pension (EPS)', 'employer', $pf['eps'], [], 301);
            $add('EDLI', 'EDLI', 'employer', $pf['edli'], [], 302);
            $add('PF_ADMIN', 'PF administration', 'employer', $pf['admin'], [], 303);
        }
        if ($st?->esic_applicable && $esic = $this->statutory->esic($statWages, $fullStatWages, $date, $employee->is_disabled_person)) {
            $add('ESIC', 'ESIC', 'deduction', $esic['employee'], ['esic_wages' => Dec::round($statWages)], 210);
            $add('ESIC_ER', 'Employer ESIC', 'employer', $esic['employer'], ['esic_wages' => Dec::round($statWages)], 310);
        }
        if ($st?->pt_applicable) {
            $add('PT', 'Professional tax', 'deduction', $this->statutory->professionalTax($gross, $state, $employee->gender, $date), ['state' => $state], 220);
        }
        if ($st?->lwf_applicable) {
            $lwf = $this->statutory->lwf($state, $date);
            $add('LWF', 'Labour welfare fund', 'deduction', $lwf['employee'], ['state' => $state], 230);
            $add('LWF_ER', 'Employer LWF', 'employer', $lwf['employer'], [], 330);
        }
        $add('TDS', 'Income tax (TDS)', 'deduction', $this->tds($employee, $st, $month, $taxable, $this->taxableMonthly($salary)), ['regime' => $st?->tax_regime ?? 'new'], 240);

        // Recoveries never push net pay below zero; the unrecovered part stays due.
        $earnings = Dec::sum(collect($lines)->where('type', 'earning')->pluck('amount'));
        $deductions = Dec::sum(collect($lines)->where('type', 'deduction')->pluck('amount'));
        $available = Dec::max($earnings->minus($deductions), 0);
        foreach (LoanInstalment::query()->with('loan.loanType')->where('status', 'due')->where('due_month', '<=', $month)->whereHas('loan', fn ($q) => $q->where('employee_id', $employee->id)->where('status', 'active'))->orderBy('due_month')->get() as $instalment) {
            $take = Dec::min(Dec::of($instalment->amount)->minus($instalment->paid_amount), $available);
            $add('LOAN', $instalment->loan->loanType->name, 'deduction', $take, ['instalment_id' => $instalment->id, 'number' => $instalment->number], 250);
            $available = $available->minus($take);
        }
        foreach (AssetRecovery::query()->with('asset')->where('employee_id', $employee->id)->where('status', 'active')->where('start_month', '<=', $month)->get() as $recovery) {
            $take = Dec::min(Dec::min($recovery->instalment_amount, Dec::of($recovery->total_amount)->minus($recovery->recovered_amount)), $available);
            $add('ASSET_RECOVERY', 'Recovery: '.$recovery->asset->name, 'deduction', $take, ['asset_recovery_id' => $recovery->id], 260);
            $available = $available->minus($take);
        }

        $sum = fn (string $type) => Dec::sum(collect($lines)->where('type', $type)->pluck('amount'));
        $earnings = $sum('earning');
        $deductions = $sum('deduction');
        $net = Dec::rupee($earnings->minus($deductions));
        $rounding = Dec::of($net)->minus($earnings->minus($deductions));
        if (! $rounding->isZero()) {
            $add('ROUNDING', 'Rounding', $rounding->isPositive() ? 'earning' : 'deduction', $rounding->abs(), [], $rounding->isPositive() ? 99 : 299);
            $earnings = $sum('earning');
            $deductions = $sum('deduction');
        }

        return [
            'slip' => ['days_in_month' => $calendar, 'payable_days' => $days['payable'], 'lop_days' => $days['lop'], 'gross_earnings' => Dec::round($earnings), 'total_deductions' => Dec::round($deductions), 'net_pay' => $net,
                'employer_cost' => Dec::round($sum('employer')), 'ctc_month' => Dec::round($earnings->plus($sum('employer'))),
                'snapshot' => ['employee_code' => $employee->employee_code, 'name' => $employee->full_name, 'designation' => $employee->designation?->name, 'department' => $employee->department?->name, 'branch' => $employee->branch->name, 'state' => $state,
                    'statutory_wages' => Dec::round($statWages), 'taxable' => Dec::round($taxable), 'regular_taxable' => Dec::round($regularTaxable), 'salary_id' => $salary->id, 'rules' => $this->statutory->used()->keys()->all()]],
            'lines' => $lines,
        ];
    }

    /** @return array{payable: string, lop: string, overtime_minutes: int, shift_allowance: string, allowance_days: int} */
    public function payableDays(Employee $employee, string $month): array
    {
        $dates = $this->attendance->employedDates($employee, $month);
        $rows = AttendanceDay::query()->where('employee_id', $employee->id)->whereIn('work_date', $dates)->with('shift:id,allowance')->get(['work_date', 'shift_id', 'status', 'payable_fraction', 'overtime_minutes', 'late_minutes']);
        $allowances = $rows->whereIn('status', ['present', 'half_day'])->map(fn ($d) => $d->shift?->allowance)->filter(fn ($a) => Dec::of($a)->isPositive());
        $payable = Dec::sum($rows->pluck('payable_fraction'));
        $lateRule = (int) Setting::get('attendance.late_marks_per_half_day', $employee->company_id, $employee->branch_id);
        if ($lateRule > 0) {
            $payable = Dec::max($payable->minus(Dec::of(intdiv($rows->where('late_minutes', '>', 0)->count(), $lateRule))->multipliedBy('0.5')), 0);
        }

        return ['payable' => Dec::round($payable), 'lop' => Dec::round(Dec::of(count($dates))->minus($payable)), 'overtime_minutes' => (int) $rows->sum('overtime_minutes'),
            'shift_allowance' => Dec::round(Dec::sum($allowances)), 'allowance_days' => $allowances->count()];
    }

    public function verify(PayrollPeriod $period, User $user): void
    {
        if ($period->status !== 'calculated') {
            throw new BusinessRuleException('Calculate payroll first.', 'PAYROLL_STATUS');
        }
        if ($period->calculated_by === $user->id) {
            throw new BusinessRuleException('Payroll must be verified by someone other than the person who calculated it.', 'MAKER_CHECKER');
        }
        $negative = $period->payslips()->where('net_pay', '<', 0)->count();
        if ($negative) {
            throw new BusinessRuleException("$negative payslips have negative net pay. Correct them first.", 'NEGATIVE_NET');
        }
        $period->update(['status' => 'verified', 'verified_by' => $user->id]);
    }

    public function submitting(Model $period): array
    {
        /** @var PayrollPeriod $period */
        if ($period->status !== 'verified') {
            throw new BusinessRuleException('Payroll must be verified before it is sent for approval.', 'PAYROLL_STATUS');
        }
        if (Setting::get('payroll.require_verified_statutory_rules', $period->company_id)) {
            $ids = $period->payslips()->pluck('snapshot')->flatMap(fn ($s) => $s['rules'] ?? [])->unique();
            $unverified = DB::table('statutory_rules')->whereIn('id', $ids)->whereNull('verified_at')->pluck('code')->unique();
            if ($unverified->isNotEmpty()) {
                throw new BusinessRuleException('Compliance has not confirmed these statutory tables yet: '.$unverified->implode(', ').'. Open Statutory Compliance > Statutory rate tables.', 'RULES_UNVERIFIED');
            }
        }

        return ['title' => "Payroll $period->month", 'amount' => Dec::round(Dec::sum($period->payslips()->pluck('net_pay'))), 'employee_id' => null];
    }

    /** Final: freeze payslips and settle everything that was recovered or paid through them. */
    public function approved(Model $period, WorkflowInstance $instance): void
    {
        /** @var PayrollPeriod $period */
        foreach ($period->payslips()->with('lines')->where('status', 'draft')->get() as $slip) {
            foreach ($slip->lines as $line) {
                $basis = $line->basis ?? [];
                if ($id = $basis['instalment_id'] ?? null) {
                    $this->payInstalment(LoanInstalment::query()->lockForUpdate()->findOrFail($id), $line->amount, $slip->id);
                } elseif ($id = $basis['asset_recovery_id'] ?? null) {
                    $recovery = AssetRecovery::query()->lockForUpdate()->findOrFail($id);
                    $recovered = Dec::of($recovery->recovered_amount)->plus($line->amount);
                    $recovery->update(['recovered_amount' => Dec::round($recovered), 'status' => $recovered->isGreaterThanOrEqualTo($recovery->total_amount) ? 'closed' : 'active']);
                } elseif ($id = $basis['adjustment_id'] ?? null) {
                    PayrollAdjustment::query()->whereKey($id)->update(['applied_payslip_id' => $slip->id]);
                } elseif ($id = $basis['incentive_payout_id'] ?? null) {
                    $payout = IncentivePayout::query()->lockForUpdate()->findOrFail($id);
                    $payout->update(['paid_amount' => Dec::round(Dec::of($payout->paid_amount)->plus($line->amount)), 'status' => 'paid']);
                }
            }
            $slip->update(['status' => 'final']);
        }
        $period->update(['status' => 'locked', 'approved_by' => auth()->id(), 'locked_at' => now()]);
    }

    public function released(Model $period, WorkflowInstance $instance): void
    {
        $period->update(['status' => 'calculated', 'verified_by' => null]);
    }

    public function publish(PayrollPeriod $period): int
    {
        if (! in_array($period->status, ['locked', 'paid'], true)) {
            throw new BusinessRuleException('Payslips can be published after payroll is approved.', 'PAYROLL_STATUS');
        }

        return DB::transaction(function () use ($period) {
            $slips = $period->payslips()->with('employee.user')->where('status', 'final')->get();
            foreach ($slips as $slip) {
                $slip->update(['status' => 'published', 'published_at' => now()]);
                $this->outbox->notify('payroll.payslip', [$slip->employee->user?->id], ['month' => CarbonImmutable::parse("$period->month-01")->format('F Y')], '/payslips', 'payslips', $slip->id);
            }

            return $slips->count();
        });
    }

    public function payInstalment(LoanInstalment $instalment, string $amount, ?int $payslipId): void
    {
        $paid = Dec::of($instalment->paid_amount)->plus($amount);
        $instalment->update(['paid_amount' => Dec::round($paid), 'status' => $paid->isGreaterThanOrEqualTo($instalment->amount) ? 'paid' : 'due', 'payslip_id' => $payslipId, 'paid_on' => Clock::today()]);
        $loan = Loan::query()->lockForUpdate()->findOrFail($instalment->loan_id);
        $outstanding = Dec::max(Dec::of($loan->outstanding)->minus($amount), 0);
        $loan->update(['outstanding' => Dec::round($outstanding), 'status' => $outstanding->isZero() ? 'closed' : $loan->status]);
    }

    /** Regular taxable pay for one full month, used to project the rest of the year. */
    private function taxableMonthly(EmployeeSalary $salary): BigDecimal
    {
        return Dec::sum($salary->items->filter(fn ($i) => $i->salaryComponent->type === 'earning' && $i->salaryComponent->is_taxable && $i->salaryComponent->calculation !== 'variable')->pluck('amount'));
    }

    private function tds(Employee $employee, ?EmployeeStatutoryDetail $st, string $month, BigDecimal $taxable, BigDecimal $projected): string
    {
        if ($st?->monthly_tds_override !== null) {
            return Dec::round($st->monthly_tds_override);
        }
        if (! $st || $st->tax_regime !== 'new') {
            // Old-regime tax depends on proofs payroll cannot see; Finance enters the monthly figure.
            return '0.00';
        }
        $d = CarbonImmutable::parse("$month-01");
        $fyStart = $d->month >= 4 ? $d->setDate($d->year, 4, 1) : $d->setDate($d->year - 1, 4, 1);
        $monthsLeft = 11 - (int) $fyStart->diffInMonths($d);
        $previous = Payslip::query()->with('lines')->where('employee_id', $employee->id)->where('status', '!=', 'draft')->whereHas('payrollPeriod', fn ($q) => $q->where('month', '>=', $fyStart->format('Y-m'))->where('month', '<', $month))->get();
        $annual = Dec::sum($previous->map(fn ($p) => $p->snapshot['taxable'] ?? '0'))->plus($taxable)->plus($projected->multipliedBy($monthsLeft));
        $deducted = Dec::sum($previous->flatMap->lines->where('component_code', 'TDS')->pluck('amount'));
        $due = Dec::of($this->statutory->annualTax($annual, $d->endOfMonth()->toDateString()))->minus($deducted);

        return Dec::rupee(Dec::max(Dec::div($due, $monthsLeft + 1), 0));
    }

    private function save(PayrollPeriod $period, Employee $employee, array $result): void
    {
        $slip = Payslip::query()->create($result['slip'] + ['payroll_period_id' => $period->id, 'employee_id' => $employee->id, 'branch_id' => $employee->branch_id, 'department_id' => $employee->department_id]);
        $slip->lines()->createMany($result['lines']);
    }
}
