<?php

namespace App\Domain\Lifecycle;

use App\Domain\Leave\LeaveService;
use App\Domain\Notifications\Outbox;
use App\Domain\Payroll\PayrollService;
use App\Domain\Payroll\Statutory;
use App\Domain\Security\ReportingService;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\AssetAssignment;
use App\Models\AssetRecovery;
use App\Models\Checklist;
use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeMovement;
use App\Models\EmployeeSalary;
use App\Models\ExpenseAdvance;
use App\Models\JobOffer;
use App\Models\KpiSheet;
use App\Models\LeaveBalance;
use App\Models\Letter;
use App\Models\Loan;
use App\Models\PayrollAdjustment;
use App\Models\Payslip;
use App\Models\Probation;
use App\Models\Resignation;
use App\Models\SalaryStructure;
use App\Models\Settlement;
use App\Models\User;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Joining, probation, movement, appraisal and exit: the steps that change the employee master. */
class LifecycleService
{
    public function __construct(private ReportingService $reporting, private LetterService $letters, private Outbox $outbox, private Statutory $statutory, private LeaveService $leave) {}

    public function nextEmployeeCode(): string
    {
        $last = Employee::query()->where('employee_code', 'regexp', '^MSPL[0-9]+$')->orderByRaw('cast(substr(employee_code, 5) as unsigned) desc')->value('employee_code');

        return 'MSPL'.str_pad((string) ((int) substr((string) $last, 4) + 1), 4, '0', STR_PAD_LEFT);
    }

    public function onEmployeeCreated(Employee $employee): void
    {
        $from = $employee->joining_date?->toDateString() ?? Clock::today();
        EmployeeAssignment::query()->create($employee->only(['branch_id', 'department_id', 'job_function_id', 'designation_id', 'grade_id', 'cost_centre_id']) + ['employee_id' => $employee->id, 'effective_from' => $from, 'reason' => 'Joining']);
        if ($employee->status === 'probation' && $employee->joining_date) {
            $this->startProbation($employee);
        }
        if (in_array($employee->status, ['pre_joining', 'probation'], true)) {
            $this->startChecklist($employee, 'onboarding', $from);
        }
    }

    public function startProbation(Employee $employee): Probation
    {
        $end = $employee->joining_date->addMonths($employee->grade?->probation_months ?? 6)->subDay()->toDateString();
        $probation = Probation::query()->firstOrCreate(['employee_id' => $employee->id, 'start_date' => $employee->joining_date->toDateString()], ['end_date' => $end]);
        $this->scheduleReviews($probation);

        return $probation;
    }

    public function scheduleReviews(Probation $probation): void
    {
        foreach ([30, 60, 90] as $mark) {
            $due = $probation->start_date->addDays($mark);
            if ($due->lte($probation->end_date)) {
                $probation->reviews()->firstOrCreate(['day_mark' => $mark], ['due_date' => $due->toDateString(), 'reviewer_id' => $probation->employee->reporting_manager_id]);
            }
        }
    }

    public function startChecklist(Employee $employee, string $type, string $baseDate): ?Checklist
    {
        $template = ChecklistTemplate::query()->with('items')->where('type', $type)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $employee->department_id))->orderByRaw('department_id is null')->first();
        if (! $template || Checklist::query()->where(['employee_id' => $employee->id, 'type' => $type, 'status' => 'open'])->exists()) {
            return null;
        }
        $checklist = Checklist::query()->create(['employee_id' => $employee->id, 'type' => $type, 'checklist_template_id' => $template->id, 'base_date' => $baseDate]);
        foreach ($template->items->sortBy('sequence') as $item) {
            $owner = match ($item->owner_type) {
                'employee' => $employee->user?->id,
                'reporting_manager' => $employee->reportingManager?->user?->id,
                default => User::role($item->owner_value ?: 'hr_admin')->where('is_active', true)->value('id'),
            };
            $checklist->items()->create(['title' => $item->title, 'category' => $item->category, 'owner_id' => $owner, 'is_mandatory' => $item->is_mandatory, 'requires_evidence' => $item->requires_evidence, 'due_date' => CarbonImmutable::parse($baseDate)->addDays($item->due_offset_days)->toDateString()]);
            $this->outbox->notify('checklist.assigned', [$owner], ['title' => $item->title, 'employee' => $employee->full_name], "/r/checklists/$checklist->id", 'checklists', $checklist->id);
        }

        return $checklist;
    }

    public function completeChecklistIfDone(Checklist $checklist): void
    {
        if ($checklist->status === 'open' && ! $checklist->items()->where('is_mandatory', true)->whereIn('status', ['pending', 'in_progress'])->exists()) {
            $checklist->update(['status' => 'completed', 'completed_at' => now()]);
        }
    }

    /** Offer accepted: candidate becomes a pre-joining employee with salary, checklist and code. */
    public function hire(JobOffer $offer): Employee
    {
        return DB::transaction(function () use ($offer) {
            $application = $offer->jobApplication()->with(['candidate', 'vacancy.branch'])->lockForUpdate()->firstOrFail();
            if ($application->stage === 'accepted' || $application->stage === 'joined') {
                throw new BusinessRuleException('This offer has already been accepted.', 'OFFER_ACCEPTED');
            }
            $c = $application->candidate;
            $v = $application->vacancy;
            $employee = Employee::query()->create(['company_id' => $v->branch->company_id, 'branch_id' => $v->branch_id, 'department_id' => $v->department_id, 'designation_id' => $v->designation_id, 'grade_id' => $v->designation->grade_id,
                'hierarchy_level' => $v->designation->hierarchy_level, 'employee_code' => $this->nextEmployeeCode(), 'first_name' => $c->first_name, 'last_name' => $c->last_name, 'personal_email' => $c->email, 'phone' => $c->phone, 'joining_date' => $offer->joining_date, 'status' => 'pre_joining']);
            $this->onEmployeeCreated($employee);
            $this->reviseSalary($employee, $offer->annual_ctc, $offer->joining_date->toDateString(), 'Offer');
            $application->update(['stage' => 'accepted']);
            $offer->update(['accepted_at' => now()]);
            $v->increment('filled');
            if ($v->filled >= $v->positions) {
                $v->update(['status' => 'filled', 'closed_on' => Clock::today()]);
            }

            return $employee;
        });
    }

    public function currentSalary(Employee $employee, string $date): ?EmployeeSalary
    {
        return app(PayrollService::class)->salaryOn($employee->id, $date);
    }

    /** New effective-dated salary, split with the same structure (or the default one). */
    public function reviseSalary(Employee $employee, string $annualCtc, string $from, string $reason, ?int $structureId = null): EmployeeSalary
    {
        return DB::transaction(function () use ($employee, $annualCtc, $from, $reason, $structureId) {
            $current = $this->currentSalary($employee, $from);
            $structure = SalaryStructure::query()->with('items.salaryComponent')->find($structureId ?? $current?->salary_structure_id)
                ?? SalaryStructure::query()->with('items.salaryComponent')->where('is_active', true)->where(fn ($q) => $q->where('grade_id', $employee->grade_id)->orWhereNull('grade_id'))->orderByRaw('grade_id is null')->first()
                ?? throw new BusinessRuleException('Create a salary structure first.', 'NO_STRUCTURE');
            $amounts = $this->split($structure, $annualCtc);
            if (EmployeeSalary::query()->where('employee_id', $employee->id)->where('effective_from', '>=', $from)->whereHas('employee', fn ($q) => $q->whereIn('id', Payslip::query()->whereNot('status', 'draft')->whereHas('payrollPeriod', fn ($p) => $p->where('end_date', '>=', $from))->select('employee_id')))->exists()) {
                throw new BusinessRuleException('Payroll was already finalised on a later salary. Use an arrear adjustment.', 'SALARY_BACKDATED', 'effective_from');
            }
            EmployeeSalary::query()->where('employee_id', $employee->id)->where('effective_from', '<', $from)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from))->update(['effective_to' => CarbonImmutable::parse($from)->subDay()->toDateString()]);
            $salary = EmployeeSalary::query()->updateOrCreate(['employee_id' => $employee->id, 'effective_from' => $from], ['salary_structure_id' => $structure->id, 'annual_ctc' => $annualCtc, 'monthly_gross' => Dec::round(Dec::sum($amounts)), 'effective_to' => null, 'reason' => $reason, 'approved_by' => auth()->id()]);
            $salary->items()->delete();
            foreach ($amounts as $componentId => $amount) {
                $salary->items()->create(['salary_component_id' => $componentId, 'amount' => $amount]);
            }

            return $salary;
        });
    }

    /**
     * Splits monthly CTC by the structure: fixed amounts, percentages of CTC or of other components,
     * and the balance to the component marked "remaining".
     *
     * @return array<int, string> component id => monthly amount
     */
    public function split(SalaryStructure $structure, string $annualCtc): array
    {
        $monthly = Dec::div($annualCtc, 12);
        $byCode = ['CTC' => $monthly];
        $amounts = [];
        $remaining = null;
        foreach ($structure->items->sortBy('salaryComponent.sequence') as $item) {
            $c = $item->salaryComponent;
            if ($c->type !== 'earning') {
                continue;
            }
            if ($c->calculation === 'remaining') {
                $remaining = $c;

                continue;
            }
            $percent = $item->percent ?? $c->percent;
            $base = $byCode[$item->percent_of ?: $c->percent_of ?: 'CTC'] ?? $monthly;
            $amount = $item->amount !== null ? Dec::round($item->amount) : Dec::rupee(Dec::percent($base, $percent));
            $byCode[$c->code] = Dec::of($amount);
            $amounts[$c->id] = $amount;
        }
        if ($remaining) {
            // Employer PF, ESIC etc. are part of CTC, so the balance leaves room for the structure's employer percentage.
            $reserve = Dec::sum($structure->items->filter(fn ($i) => $i->salaryComponent->type === 'employer')->map(fn ($i) => $i->amount ?? Dec::percent($byCode[$i->percent_of ?: 'CTC'] ?? $monthly, $i->percent)));
            $left = $monthly->minus(Dec::sum($amounts))->minus($reserve);
            if ($left->isNegative()) {
                throw new BusinessRuleException('The salary structure adds up to more than the CTC.', 'STRUCTURE_OVER', 'annual_ctc');
            }
            $amounts[$remaining->id] = Dec::round($left);
        }

        return $amounts;
    }

    public function applyMovement(EmployeeMovement $m): void
    {
        DB::transaction(function () use ($m) {
            $m = EmployeeMovement::query()->lockForUpdate()->findOrFail($m->id);
            if ($m->applied_at || $m->status !== 'approved') {
                return;
            }
            $e = $m->employee;
            $from = $m->effective_date->toDateString();
            $m->forceFill(['previous_values' => $e->only(['branch_id', 'department_id', 'designation_id', 'grade_id', 'reporting_manager_id']), 'applied_at' => now()])->save();
            $this->reporting->assign($e, ['branch_id' => $m->to_branch_id, 'department_id' => $m->to_department_id, 'designation_id' => $m->to_designation_id, 'grade_id' => $m->to_grade_id], $from, $m->type);
            $m->to_designation_id && $e->update(['hierarchy_level' => $m->toDesignation->hierarchy_level]);
            $m->to_manager_id && $this->reporting->setManager($e, $m->to_manager_id, $from, reason: $m->type);
            $m->new_annual_ctc && $this->reviseSalary($e, $m->new_annual_ctc, $from, ucwords(str_replace('_', ' ', $m->type)));
            $code = ['transfer' => 'TRANSFER', 'promotion' => 'PROMOTION', 'salary_revision' => 'INCREMENT'][$m->type] ?? null;
            $code && $this->letters->issue($code, $e->refresh(), ['effective_date' => $m->effective_date->format('d/m/Y')]);
        });
    }

    public function applyDueMovements(): int
    {
        $due = EmployeeMovement::query()->where('status', 'approved')->whereNull('applied_at')->where('effective_date', '<=', Clock::today())->get();
        $due->each(fn ($m) => $this->applyMovement($m));

        return $due->count();
    }

    public function openAppraisals(AppraisalCycle $cycle): int
    {
        $count = 0;
        foreach (Employee::query()->working()->where('company_id', $cycle->company_id)->with('user')->get() as $e) {
            $appraisal = Appraisal::query()->firstOrCreate(['appraisal_cycle_id' => $cycle->id, 'employee_id' => $e->id], ['appraisal_date' => $cycle->due_date]);
            $this->scoreAppraisal($appraisal);
            $count += $appraisal->wasRecentlyCreated ? 1 : 0;
            $appraisal->wasRecentlyCreated && $this->outbox->notify('appraisal.due', [$e->user?->id, $e->reportingManager?->user?->id], ['employee' => $e->full_name, 'date' => $cycle->due_date->format('d/m/Y')], "/r/appraisals/$appraisal->id", 'appraisals', $appraisal->id);
        }
        $cycle->update(['status' => 'open']);

        return $count;
    }

    /** Final score = KPI average (from the integrated KPI module) and competencies, by the cycle's weights. */
    public function scoreAppraisal(Appraisal $a): void
    {
        $cycle = $a->appraisalCycle;
        $sheets = KpiSheet::query()->where('employee_id', $a->employee_id)->whereBetween('month', [$cycle->from_month, $cycle->to_month])->get(['total_score', 'rating']);
        $kpi = $sheets->isEmpty() ? null : Dec::round(Dec::div(Dec::sum($sheets->pluck('total_score')), $sheets->count()));
        $rating = $sheets->isEmpty() ? null : Dec::round(Dec::div(Dec::sum($sheets->pluck('rating')), $sheets->count()));
        $scores = $a->scores()->with('competency')->whereNotNull('manager_score')->get();
        $competency = $scores->isEmpty() ? null : Dec::round(Dec::div(Dec::sum($scores->pluck('manager_score'))->multipliedBy(100), $scores->sum('competency.max_score')));
        $final = match (true) {
            $kpi !== null && $competency !== null => Dec::round(Dec::percent($kpi, $cycle->kpi_weight)->plus(Dec::percent($competency, $cycle->competency_weight))),
            default => $kpi ?? $competency,
        };
        $a->forceFill(['kpi_average_score' => $kpi, 'kpi_average_rating' => $rating, 'competency_score' => $competency, 'final_score' => $final])->save();
    }

    /** Full & final settlement from live balances; every line shows its working. */
    public function prepareSettlement(Resignation $r): Settlement
    {
        return DB::transaction(function () use ($r) {
            $e = $r->employee;
            $last = $r->approved_last_day->toDateString();
            $settlement = Settlement::query()->firstOrCreate(['employee_id' => $e->id, 'resignation_id' => $r->id], ['settlement_date' => $last]);
            if (! in_array($settlement->status ?? 'draft', ['draft', 'returned'], true)) {
                throw new BusinessRuleException('This settlement is already submitted.', 'SETTLEMENT_STATUS');
            }
            $settlement->lines()->delete();
            $line = fn (string $name, string $type, $amount, array $basis = []) => Dec::of($amount)->isPositive() && $settlement->lines()->create(['name' => $name, 'type' => $type, 'amount' => Dec::round($amount), 'basis' => $basis]);
            $salary = $this->currentSalary($e, $last) ?? throw new BusinessRuleException('No salary is recorded for this employee.', 'NO_SALARY');
            $payroll = app(PayrollService::class);

            $month = substr($last, 0, 7);
            if (! Payslip::query()->where('employee_id', $e->id)->where('status', '!=', 'draft')->whereHas('payrollPeriod', fn ($q) => $q->where('month', $month))->exists()) {
                $slip = $payroll->compute($e, $salary, $month);
                $line("Salary for $month (net of statutory deductions)", 'earning', Dec::sum(collect($slip['lines'])->where('type', 'earning')->pluck('amount'))->minus(Dec::sum(collect($slip['lines'])->where('type', 'deduction')->whereNotIn('component_code', ['LOAN', 'ASSET_RECOVERY'])->pluck('amount'))), ['payable_days' => $slip['slip']['payable_days']]);
            }
            $wages = Dec::sum($salary->items->filter(fn ($i) => $i->salaryComponent->is_wage)->pluck('amount'));
            $gross = Dec::sum($salary->items->filter(fn ($i) => $i->salaryComponent->type === 'earning' && $i->salaryComponent->calculation !== 'variable')->pluck('amount'));
            $wages = $this->statutory->wages($wages, $gross, $last);
            $daily = Dec::div($wages, config('hrms.settlement.encashment_days_basis'));
            $year = $this->leave->year($last, $e->company_id);
            foreach (LeaveBalance::query()->with('leaveType')->where('employee_id', $e->id)->where('year', $year)->where('balance', '>', 0)->get() as $b) {
                if ($this->leave->policy($e, $b->leave_type_id, $last)?->encashable) {
                    $line("Leave encashment: {$b->leaveType->name}", 'earning', Dec::rupee($daily->multipliedBy($b->balance)), ['days' => $b->balance, 'per_day' => Dec::round($daily)]);
                }
            }
            if ($e->joining_date) {
                $months = (int) $e->joining_date->diffInMonths(CarbonImmutable::parse($last)->addDay());
                $line('Gratuity', 'earning', $this->statutory->gratuity($wages, $months, $last, $e->employment_type === 'contract'), ['service_months' => $months, 'wages' => Dec::round($wages)]);
            }
            foreach (PayrollAdjustment::query()->where('employee_id', $e->id)->where('status', 'approved')->whereNull('applied_payslip_id')->where('month', '>', $month)->get() as $adj) {
                $line($adj->name, $adj->type, $adj->amount, ['adjustment_id' => $adj->id]);
            }
            $served = (int) $r->submitted_on->diffInDays($r->approved_last_day);
            if ($served < $r->notice_days) {
                $line('Notice period shortfall', 'deduction', Dec::rupee(Dec::div($gross, 30)->multipliedBy($r->notice_days - $served)), ['days' => $r->notice_days - $served]);
            }
            foreach (Loan::query()->with('loanType')->where('employee_id', $e->id)->where('status', 'active')->get() as $loan) {
                $line("Outstanding {$loan->loanType->name}", 'deduction', $loan->outstanding, ['loan_id' => $loan->id]);
            }
            foreach (AssetRecovery::query()->with('asset')->where('employee_id', $e->id)->where('status', 'active')->get() as $rec) {
                $line('Asset recovery: '.$rec->asset->name, 'deduction', Dec::of($rec->total_amount)->minus($rec->recovered_amount), ['asset_recovery_id' => $rec->id]);
            }
            $advance = Dec::sum(ExpenseAdvance::query()->where('employee_id', $e->id)->whereNotNull('paid_at')->get()->map(fn ($a) => Dec::of($a->amount)->minus($a->settled_amount)));
            $line('Unsettled expense advances', 'deduction', $advance);
            $lines = $settlement->lines()->get();
            $earn = Dec::sum($lines->where('type', 'earning')->pluck('amount'));
            $ded = Dec::sum($lines->where('type', 'deduction')->pluck('amount'));
            $settlement->forceFill(['status' => 'draft', 'total_earnings' => Dec::round($earn), 'total_deductions' => Dec::round($ded), 'net_payable' => Dec::round($earn->minus($ded))])->save();

            return $settlement;
        });
    }

    public function completeExit(Settlement $s): void
    {
        $e = $s->employee;
        if (AssetAssignment::query()->where('employee_id', $e->id)->whereNull('returned_on')->exists()) {
            throw new BusinessRuleException('Company assets are still with the employee. Record their return first.', 'ASSETS_PENDING');
        }
        if (Checklist::query()->where(['employee_id' => $e->id, 'type' => 'exit', 'status' => 'open'])->exists()) {
            throw new BusinessRuleException('The exit clearance checklist is not complete.', 'CLEARANCE_PENDING');
        }
        DB::transaction(function () use ($s, $e) {
            $s->update(['paid_at' => now()]);
            $s->resignation?->update(['exited_at' => now()]);
            foreach (Loan::query()->where('employee_id', $e->id)->where('status', 'active')->get() as $loan) {
                $loan->instalments()->where('status', 'due')->update(['status' => 'paid', 'paid_on' => Clock::today()]);
                $loan->update(['outstanding' => 0, 'status' => 'closed']);
            }
            AssetRecovery::query()->where('employee_id', $e->id)->where('status', 'active')->update(['status' => 'closed']);
            $this->reporting->changeStatus($e, 'resigned', $e->last_working_day?->toDateString(), 'Exit completed');
            $this->letters->issue('RELIEVING', $e);
            $this->letters->issue('EXPERIENCE', $e);
        });
    }

    public function letter(string $code, Employee $employee): ?Letter
    {
        return $this->letters->issue($code, $employee);
    }
}
