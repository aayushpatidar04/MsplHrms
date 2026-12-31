<?php

namespace App\Domain\Workflow;

use App\Models\ApprovalDelegation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ReportingLine;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

class ApproverResolver
{
    /** @return list<int> user ids, never including the requester */
    public function resolve(string $type, ?string $value, WorkflowInstance $instance, ?int $alternateUserId = null, bool $processing = false): array
    {
        $employee = $instance->employee;
        // Final processing (recording, paying) may be done by the HR/Finance user who raised it; approval may not.
        $blocked = array_filter([$processing ? null : $instance->initiator_id, $employee?->user?->id]);
        $candidates = match ($type) {
            'reporting_manager' => $this->manager($employee),
            'second_level_manager' => $this->manager($employee?->reportingManager),
            'department_head' => $this->departmentHead($employee, $instance),
            'management' => $this->role('management', $instance),
            'role' => $this->role((string) $value, $instance),
            'user' => [(int) $value],
            default => [],
        };
        $allowed = $this->active(array_diff($candidates, $blocked));
        if ($allowed === [] && $alternateUserId) {
            $allowed = $this->active(array_diff([$alternateUserId], $blocked));
        }
        // Nobody suitable (vacant manager, or the requester is their own approver): climb the ladder.
        foreach (['second_level_manager', 'department_head', 'management'] as $next) {
            if ($allowed !== [] || $type === 'role') {
                break;
            }
            if ($next !== $type) {
                $ids = match ($next) {
                    'second_level_manager' => $this->manager($employee?->reportingManager),
                    'department_head' => $this->departmentHead($employee, $instance),
                    default => $this->role('management', $instance),
                };
                $allowed = $this->active(array_diff($ids, $blocked));
            }
        }
        if ($allowed === []) {
            $allowed = $this->active(array_diff([...$this->role('hr_admin', $instance), ...$this->role('system_admin', $instance)], $blocked));
        }

        return array_values(array_unique($allowed));
    }

    public function delegateFor(int $userId, string $requestType): int
    {
        $today = Clock::today();
        $delegate = ApprovalDelegation::query()->where('delegator_id', $userId)->where('is_active', true)
            ->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)
            ->where(fn ($q) => $q->whereNull('request_type')->orWhere('request_type', $requestType))
            ->orderByRaw('request_type is null')->first();

        return $delegate && $this->active([$delegate->delegate_id]) ? $delegate->delegate_id : $userId;
    }

    private function manager(?Employee $employee): array
    {
        if (! $employee) {
            return [];
        }
        $today = Clock::today();
        $acting = ReportingLine::query()->where('employee_id', $employee->id)->whereIn('type', ['acting', 'temporary'])
            ->where('effective_from', '<=', $today)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))->value('manager_id');

        return $this->users([$acting ?: $employee->reporting_manager_id]);
    }

    private function departmentHead(?Employee $employee, WorkflowInstance $instance): array
    {
        $subject = $instance->subject;
        $departmentId = $subject?->getAttribute('department_id') ?? $employee?->department_id;
        $branchId = $subject?->getAttribute('branch_id') ?? $employee?->branch_id;
        while ($departmentId) {
            $head = DB::table('department_branch')->where('department_id', $departmentId)->where('branch_id', $branchId)->value('head_employee_id');
            $department = Department::query()->find($departmentId);
            $head ??= $department?->head_employee_id;
            if ($head && $head !== $employee?->id) {
                return $this->users([$head]);
            }
            $departmentId = $department?->parent_id;
        }

        return [];
    }

    private function role(string $role, WorkflowInstance $instance): array
    {
        $companyId = $instance->employee?->company_id;

        return User::query()->whereHas('roles', fn ($q) => $q->where('name', $role))->with('employee')->get()
            ->filter(fn ($u) => ! $companyId || ! $u->employee || $u->employee->company_id === $companyId || $u->dataScopes()->whereIn('scope_type', ['company_all', 'company'])->exists())
            ->pluck('id')->all();
    }

    private function users(array $employeeIds): array
    {
        return User::query()->whereIn('employee_id', array_filter($employeeIds))->pluck('id')->all();
    }

    private function active(array $ids): array
    {
        return $ids === [] ? [] : User::query()->whereIn('id', $ids)->where('is_active', true)->pluck('id')->all();
    }
}
