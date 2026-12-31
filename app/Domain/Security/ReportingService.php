<?php

namespace App\Domain\Security;

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeStatusHistory;
use App\Models\ReportingLine;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Effective-dated reporting lines, unit assignments and employment status. */
class ReportingService
{
    public function __construct(private DataScope $scope) {}

    public function setManager(Employee $employee, ?int $managerId, string $from, string $type = 'primary', ?string $to = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($employee, $managerId, $from, $type, $to, $reason) {
            if ($managerId !== null) {
                $this->assertNoCycle($employee->id, $managerId);
            }
            $previousDay = CarbonImmutable::parse($from)->subDay()->toDateString();
            if ($type === 'primary') {
                ReportingLine::query()->where('employee_id', $employee->id)->where('type', 'primary')->whereNull('effective_to')
                    ->where('effective_from', '<', $from)->update(['effective_to' => $previousDay]);
                ReportingLine::query()->where('employee_id', $employee->id)->where('type', 'primary')->where('effective_from', '>=', $from)->delete();
            }
            if ($managerId !== null) {
                ReportingLine::query()->create(['employee_id' => $employee->id, 'manager_id' => $managerId, 'type' => $type, 'effective_from' => $from, 'effective_to' => $to, 'reason' => $reason]);
            }
            if ($type === 'primary' && $from <= Clock::today()) {
                $employee->forceFill(['reporting_manager_id' => $managerId])->save();
            }
        });
        $this->scope->forget();
    }

    public function assertNoCycle(int $employeeId, int $managerId): void
    {
        if ($employeeId === $managerId) {
            throw new BusinessRuleException('An employee cannot report to themselves.', 'CIRCULAR_REPORTING', 'manager_id');
        }
        if (in_array($managerId, $this->scope->reportsOf($employeeId), true)) {
            throw new BusinessRuleException('This would create a circular reporting relationship: the chosen manager already reports to this employee.', 'CIRCULAR_REPORTING', 'manager_id');
        }
    }

    /** Closes the current assignment and opens a new one; copies it to the employee when it is already effective. */
    public function assign(Employee $employee, array $changes, string $from, ?string $reason = null): void
    {
        DB::transaction(function () use ($employee, $changes, $from, $reason) {
            $columns = ['branch_id', 'department_id', 'job_function_id', 'designation_id', 'grade_id', 'cost_centre_id'];
            $next = array_merge($employee->only($columns), array_filter(array_intersect_key($changes, array_flip($columns))));
            EmployeeAssignment::query()->where('employee_id', $employee->id)->where('effective_from', '>=', $from)->delete();
            EmployeeAssignment::query()->where('employee_id', $employee->id)->whereNull('effective_to')
                ->update(['effective_to' => CarbonImmutable::parse($from)->subDay()->toDateString()]);
            EmployeeAssignment::query()->create($next + ['employee_id' => $employee->id, 'effective_from' => $from, 'reason' => $reason]);
            if ($from <= Clock::today()) {
                $employee->fill($next)->save();
            }
        });
        $this->scope->forget();
    }

    public function changeStatus(Employee $employee, string $status, ?string $date = null, ?string $remarks = null): void
    {
        if ($employee->status === $status) {
            return;
        }
        EmployeeStatusHistory::query()->create(['employee_id' => $employee->id, 'from_status' => $employee->status, 'to_status' => $status,
            'effective_date' => $date ?? Clock::today(), 'remarks' => $remarks, 'changed_by' => auth()->id()]);
        $employee->forceFill(['status' => $status])->save();
        if (in_array($status, ['resigned', 'terminated', 'retired'], true) && $employee->user) {
            $employee->user->tokens()->delete();
            $employee->user->devices()->update(['revoked_at' => now()]);
            $employee->user->forceFill(['is_active' => false])->save();
        }
    }
}
