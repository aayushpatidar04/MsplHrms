<?php

namespace App\Domain\Leave;

use App\Contracts\WorkflowEffect;
use App\Domain\Attendance\AttendanceService;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveLedgerEntry;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Balance = ledger. Applying holds days in `pending`; approval turns the hold into a ledger debit. */
class LeaveService implements WorkflowEffect
{
    public function __construct(private AttendanceService $attendance) {}

    public function year(string $date, int $companyId): int
    {
        return Clock::financialYear($date, (int) Setting::get('leave.year_start_month', $companyId));
    }

    /** Working days in the range; weekly offs and holidays are free unless the sandwich rule is on. */
    public function days(Employee $employee, string $from, string $to, bool $half = false): string
    {
        if ($half) {
            return $this->attendance->dayType($employee, $from) === 'working' ? '0.50' : '0.00';
        }
        $sandwich = (bool) Setting::get('leave.sandwich_rule', $employee->company_id, $employee->branch_id);
        $days = 0;
        for ($d = CarbonImmutable::parse($from); $d->lte(CarbonImmutable::parse($to)); $d = $d->addDay()) {
            $days += $sandwich || $this->attendance->dayType($employee, $d->toDateString()) === 'working' ? 1 : 0;
        }

        return Dec::round($days);
    }

    public function policy(Employee $employee, int $leaveTypeId, string $date): ?LeavePolicy
    {
        return LeavePolicy::query()->where('leave_type_id', $leaveTypeId)->where('company_id', $employee->company_id)
            ->where('effective_from', '<=', $date)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->where(fn ($q) => $q->whereNull('grade_id')->orWhere('grade_id', $employee->grade_id))
            ->orderByRaw('(branch_id is not null) + (grade_id is not null) desc')->orderByDesc('effective_from')->first();
    }

    public function submitting(Model $request): array
    {
        /** @var LeaveRequest $request */
        $employee = $request->employee;
        $type = $request->leaveType;
        $from = $request->from_date->toDateString();
        $to = $request->is_half_day ? $from : $request->to_date->toDateString();
        $fail = fn (string $message, string $code, string $field = 'from_date') => throw new BusinessRuleException($message, $code, $field);
        $to < $from && $fail('The end date is before the start date.', 'LEAVE_DATES', 'to_date');
        $request->is_half_day && ! $type->allow_half_day && $fail("$type->name cannot be taken as a half day.", 'LEAVE_HALF_DAY', 'is_half_day');
        $type->gender && $type->gender !== $employee->gender && $fail("$type->name is not applicable to you.", 'LEAVE_NOT_ELIGIBLE', 'leave_type_id');
        $this->attendance->assertUnlocked($employee, $from);
        $overlap = LeaveRequest::query()->where('employee_id', $employee->id)->whereKeyNot($request->id)->whereIn('status', ['pending_approval', 'approved'])->where('from_date', '<=', $to)->where('to_date', '>=', $from)->first();
        if ($overlap && ! ($overlap->is_half_day && $request->is_half_day && $overlap->half_day_session !== $request->half_day_session)) {
            $fail('You already have leave applied for these dates.', 'LEAVE_OVERLAP');
        }
        $days = $this->days($employee, $from, $to, $request->is_half_day);
        Dec::of($days)->isZero() && $fail('The selected dates are already holidays or weekly offs.', 'LEAVE_ZERO_DAYS');
        $policy = $this->policy($employee, $type->id, $from) ?? $fail("No policy is configured for $type->name.", 'LEAVE_NO_POLICY', 'leave_type_id');
        $policy->max_consecutive_days && Dec::of($days)->isGreaterThan($policy->max_consecutive_days) && $fail("At most {$policy->max_consecutive_days} days can be taken together.", 'LEAVE_TOO_LONG', 'to_date');
        $policy->min_service_days && $employee->joining_date && $employee->joining_date->diffInDays($from) < $policy->min_service_days && $fail("Available after $policy->min_service_days days of service.", 'LEAVE_SERVICE', 'leave_type_id');
        $type->requires_document_after_days !== null && Dec::of($days)->isGreaterThan($type->requires_document_after_days) && ! $request->document_path && $fail('Please attach a supporting document.', 'LEAVE_DOCUMENT', 'document_path');
        if ($type->is_paid) {
            // Row lock: two simultaneous applications cannot both use the last day of balance.
            $balance = $this->lockedBalance($employee->id, $type->id, $this->year($from, $employee->company_id));
            $available = Dec::of($balance->balance)->minus($balance->pending);
            if (! $policy->allow_negative && $available->isLessThan($days)) {
                $fail('Not enough balance: '.Dec::round($available).' days available, '.Dec::round($days).' requested.', 'LEAVE_BALANCE', 'leave_type_id');
            }
            $balance->update(['pending' => Dec::round(Dec::of($balance->pending)->plus($days))]);
        }
        $request->forceFill(['days' => $days, 'to_date' => $to])->save();

        return ['title' => "$type->name: ".Dec::round($days).' day(s) from '.$request->from_date->format('d/m/Y'), 'days' => $days];
    }

    public function approved(Model $request, WorkflowInstance $instance): void
    {
        /** @var LeaveRequest $request */
        if ($request->leaveType->is_paid) {
            $this->hold($request, false);
            $this->post($request->employee_id, $request->leave_type_id, $this->yearOf($request), 'debit', '-'.$request->days, "LR-$request->id-$instance->id", $request->from_date->toDateString(), 'Leave taken');
        }
        $this->refreshDays($request);
    }

    public function released(Model $request, WorkflowInstance $instance): void
    {
        /** @var LeaveRequest $request */
        $request->leaveType->is_paid && $this->hold($request, false);
    }

    /** Cancel leave that was already approved: the debit is reversed, never deleted. */
    public function cancelApproved(LeaveRequest $request, ?string $reason = null): void
    {
        DB::transaction(function () use ($request, $reason) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== 'approved') {
                throw new BusinessRuleException('Only approved leave can be cancelled here.', 'LEAVE_STATUS');
            }
            $this->attendance->assertUnlocked($request->employee, $request->from_date->toDateString());
            if ($request->leaveType->is_paid) {
                $this->post($request->employee_id, $request->leave_type_id, $this->yearOf($request), 'reversal', $request->days, "LRC-$request->id", Clock::today(), $reason ?: 'Leave cancelled');
            }
            $request->update(['status' => 'cancelled']);
            $this->refreshDays($request);
        });
    }

    public function post(int $employeeId, int $typeId, int $year, string $entryType, string $days, string $reference, string $date, ?string $remarks = null): ?LeaveLedgerEntry
    {
        return DB::transaction(function () use ($employeeId, $typeId, $year, $entryType, $days, $reference, $date, $remarks) {
            $balance = $this->lockedBalance($employeeId, $typeId, $year);
            $existing = LeaveLedgerEntry::query()->where(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'entry_type' => $entryType, 'reference' => $reference])->first();
            if ($existing) {
                return null;
            }
            $after = Dec::round(Dec::of($balance->balance)->plus($days));
            $balance->update(['balance' => $after]);

            return LeaveLedgerEntry::query()->create(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'year' => $year, 'entry_type' => $entryType, 'days' => Dec::round($days), 'balance_after' => $after, 'entry_date' => $date, 'reference' => $reference, 'remarks' => $remarks]);
        });
    }

    /** Idempotent: each month (or year) is credited once per employee and leave type. */
    public function accrue(string $date): int
    {
        $count = 0;
        $month = substr($date, 0, 7);
        foreach (Employee::query()->working()->cursor() as $employee) {
            foreach (LeaveType::query()->where('is_active', true)->where('is_paid', true)->get() as $type) {
                $policy = $this->policy($employee, $type->id, $date);
                if (! $policy || $policy->accrual === 'none' || ($type->gender && $type->gender !== $employee->gender)) {
                    continue;
                }
                $year = $this->year($date, $employee->company_id);
                [$days, $reference] = $policy->accrual === 'monthly'
                    ? [$this->monthlyCredit($policy, $date, $employee->company_id), "ACR-$month"]
                    : [$this->yearlyQuota($employee, $policy, $year), "ACR-$year"];
                if (Dec::of($days)->isPositive() && $this->post($employee->id, $type->id, $year, 'accrual', $days, $reference, $date, 'Leave credit')) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /** Year end: carry forward up to the policy limit, lapse the rest. */
    public function closeYear(int $year): int
    {
        $count = 0;
        foreach (LeaveBalance::query()->where('year', $year)->where('balance', '>', 0)->with('employee')->get() as $balance) {
            $startMonth = (int) Setting::get('leave.year_start_month', $balance->employee->company_id);
            $firstDay = CarbonImmutable::create($year + 1, $startMonth, 1)->toDateString();
            $policy = $this->policy($balance->employee, $balance->leave_type_id, $firstDay);
            $carry = Dec::min($balance->balance, $policy?->max_carry_forward ?? 0);
            if ($this->post($balance->employee_id, $balance->leave_type_id, $year, 'expiry', '-'.$balance->balance, "CLOSE-$year", $firstDay, 'Year closed')) {
                $carry->isPositive() && $this->post($balance->employee_id, $balance->leave_type_id, $year + 1, 'carry_forward', (string) $carry, "CF-$year", $firstDay, "Carried forward from $year");
                $count++;
            }
        }

        return $count;
    }

    /** Twelve monthly credits always add up to exactly the annual quota (8 days gives 0.67, 0.66, 0.67 ...). */
    private function monthlyCredit(LeavePolicy $policy, string $date, int $companyId): string
    {
        $n = ((int) substr($date, 5, 2) - (int) Setting::get('leave.year_start_month', $companyId) + 12) % 12 + 1;
        $upTo = fn (int $months) => Dec::of(Dec::round(Dec::div(Dec::of($policy->annual_quota)->multipliedBy($months), 12)));

        return Dec::round($upTo($n)->minus($upTo($n - 1)));
    }

    private function yearlyQuota(Employee $employee, LeavePolicy $policy, int $year): string
    {
        $start = CarbonImmutable::create($year, (int) Setting::get('leave.year_start_month', $employee->company_id), 1);
        if (! $employee->joining_date || $employee->joining_date->lte($start)) {
            return Dec::round($policy->annual_quota);
        }
        $months = max(0, 12 - (int) $start->diffInMonths($employee->joining_date->startOfMonth()));

        // Joined mid-year: pro-rata, rounded to the nearest half day.
        return Dec::round(Dec::of(Dec::round(Dec::div($policy->annual_quota, 12)->multipliedBy($months)->multipliedBy(2), 0))->multipliedBy('0.5'));
    }

    private function hold(LeaveRequest $request, bool $add): void
    {
        $balance = $this->lockedBalance($request->employee_id, $request->leave_type_id, $this->yearOf($request));
        $next = $add ? Dec::of($balance->pending)->plus($request->days) : Dec::of($balance->pending)->minus($request->days);
        $balance->update(['pending' => Dec::round(Dec::max($next, 0))]);
    }

    private function yearOf(LeaveRequest $request): int
    {
        return $this->year($request->from_date->toDateString(), $request->employee->company_id);
    }

    private function lockedBalance(int $employeeId, int $typeId, int $year): LeaveBalance
    {
        LeaveBalance::query()->insertOrIgnore(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'year' => $year, 'balance' => 0, 'pending' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return LeaveBalance::query()->where(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'year' => $year])->lockForUpdate()->firstOrFail();
    }

    private function refreshDays(LeaveRequest $request): void
    {
        for ($d = CarbonImmutable::parse($request->from_date); $d->lte($request->to_date) && $d->toDateString() <= Clock::today(); $d = $d->addDay()) {
            $this->attendance->calculate($request->employee, $d->toDateString());
        }
    }
}
