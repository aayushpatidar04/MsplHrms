<?php

namespace App\Domain\Security;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAdditionalUnit;
use App\Models\ReportingLine;
use App\Models\User;
use App\Support\Clock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for "whose records may this user see".
 * Hierarchy level supplies a default reach (own reports, headed departments);
 * anything wider must be granted explicitly in user_data_scopes.
 */
class DataScope
{
    /** @var array<int, array{all: bool, ids: list<int>}> */
    private array $cache = [];

    public function seesEveryone(User $user): bool
    {
        return $this->resolve($user)['all'];
    }

    public function canSeeEmployee(User $user, ?int $employeeId): bool
    {
        if ($employeeId === null) {
            return false;
        }
        $scope = $this->resolve($user);

        return $scope['all'] || in_array($employeeId, $scope['ids'], true);
    }

    /** Limits any query that has an employee column. */
    public function limit(Builder $query, User $user, string $column = 'employee_id'): Builder
    {
        $scope = $this->resolve($user);

        return $scope['all'] ? $query : $query->whereIn($column, $scope['ids']);
    }

    public function employees(User $user): Builder
    {
        return $this->limit(Employee::query(), $user, 'employees.id');
    }

    /** @return list<int>|null null means every branch */
    public function branchIds(User $user): ?array
    {
        if ($this->seesEveryone($user)) {
            return null;
        }
        $granted = $user->dataScopes()->where('scope_type', 'branch')->pluck('scope_id');
        $companies = $user->dataScopes()->where('scope_type', 'company')->pluck('scope_id');

        return $granted->merge(DB::table('branches')->whereIn('company_id', $companies)->pluck('id'))
            ->push($user->employee?->branch_id)->filter()->unique()->map(fn ($i) => (int) $i)->values()->all();
    }

    /** @return list<int> direct and indirect reports */
    public function reportsOf(int $employeeId, bool $indirect = true): array
    {
        $today = Clock::today();
        $seen = [];
        $frontier = [$employeeId];
        do {
            $next = ReportingLine::query()->whereIn('manager_id', $frontier)
                ->where('effective_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
                ->pluck('employee_id')->map(fn ($i) => (int) $i)->unique()
                ->reject(fn ($i) => $i === $employeeId || isset($seen[$i]))->values()->all();
            foreach ($next as $id) {
                $seen[$id] = true;
            }
            $frontier = $next;
        } while ($indirect && $frontier !== []);

        return array_keys($seen);
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    /** @return array{all: bool, ids: list<int>} */
    private function resolve(User $user): array
    {
        return $this->cache[$user->id] ??= $this->build($user);
    }

    private function build(User $user): array
    {
        $scopes = $user->dataScopes()->get();
        if ($scopes->contains('scope_type', 'company_all')) {
            return ['all' => true, 'ids' => []];
        }
        $me = $user->employee;
        $ids = collect($me ? [$me->id] : []);
        $by = fn (string $type) => $scopes->where('scope_type', $type)->pluck('scope_id')->filter()->all();

        if ($companies = $by('company')) {
            $ids = $ids->merge(Employee::query()->whereIn('company_id', $companies)->pluck('id'));
        }
        // Branch and department grants on the same user intersect: "Sales in Ahmedabad", not "Sales or Ahmedabad".
        $branches = $by('branch');
        $departments = $this->withChildren($by('department'));
        if ($branches || $departments) {
            $ids = $ids->merge(Employee::query()
                ->when($branches, fn ($q) => $q->where(fn ($q) => $q->whereIn('branch_id', $branches)
                    ->orWhereIn('id', EmployeeAdditionalUnit::query()->where('unit_type', 'branch')->whereIn('unit_id', $branches)
                        ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', Clock::today()))->select('employee_id'))))
                ->when($departments, fn ($q) => $q->whereIn('department_id', $departments))->pluck('id'));
        }
        if ($functions = $by('job_function')) {
            $ids = $ids->merge(Employee::query()->whereIn('job_function_id', $functions)->pluck('id'));
        }
        $ids = $ids->merge($by('employee'));
        if ($me) {
            $level = $me->hierarchy_level;
            if ($level <= 3 || $scopes->contains('scope_type', 'indirect_reports') || $scopes->contains('scope_type', 'team')) {
                $ids = $ids->merge($this->reportsOf($me->id));
            } elseif ($scopes->contains('scope_type', 'direct_reports') || $this->reportsOf($me->id, false) !== []) {
                $ids = $ids->merge($this->reportsOf($me->id, false));
            }
            if ($level <= 2) {
                $headed = $this->withChildren(Department::query()->where('head_employee_id', $me->id)->pluck('id')->all());
                $ids = $ids->merge(Employee::query()->whereIn('department_id', $headed)->pluck('id'));
                foreach (DB::table('department_branch')->where('head_employee_id', $me->id)->get() as $row) {
                    $ids = $ids->merge(Employee::query()->where('branch_id', $row->branch_id)
                        ->whereIn('department_id', $this->withChildren([$row->department_id]))->pluck('id'));
                }
            }
        }

        return ['all' => false, 'ids' => $ids->map(fn ($i) => (int) $i)->unique()->values()->all()];
    }

    /** @return list<int> */
    private function withChildren(array $ids): array
    {
        $all = $ids;
        while ($ids !== []) {
            $ids = Department::query()->whereIn('parent_id', $ids)->whereNotIn('id', $all)->pluck('id')->all();
            $all = [...$all, ...$ids];
        }

        return array_values(array_unique(array_map('intval', $all)));
    }
}
