<?php

namespace App\Domain\Resources;

use App\Domain\Security\DataScope;
use App\Models\User;
use App\Support\Clock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Decides, on the server, which rows, columns and actions of a resource a user may use. */
class Access
{
    /** Shared tables that belong to a branch: limited to the user's branches. */
    private const BRANCH_BOUND = ['assets', 'vacancies', 'manpower_requisitions', 'manpower_budgets', 'revenue_figures', 'biometric_devices'];

    public function __construct(private Registry $registry, private DataScope $scope) {}

    public function can(User $user, string $key, string $action): bool
    {
        $module = $this->registry->get($key)['module'];

        return $user->allows("$module.$action") && ! $this->tableBlocked($user, $key);
    }

    /** May the user open the list at all? */
    public function mayList(User $user, string $key): bool
    {
        $d = $this->registry->get($key);
        if ($d['scope'] === 'public' || $this->can($user, $key, 'view') || ($key === 'approval_delegations' && $this->isApprover($user))) {
            return true;
        }
        $parent = Registry::PARENTS[$key] ?? null;

        return $user->employee_id !== null && (isset($d['self']) || ($parent && isset($this->registry->get($parent[1])['self'])));
    }

    public function query(User $user, string $key): Builder
    {
        $d = $this->registry->get($key);
        $query = $this->registry->model($key)::query();
        if (! $this->mayList($user, $key)) {
            return $query->whereRaw('1 = 0');
        }
        $wide = $this->can($user, $key, 'view');

        if ($parent = Registry::PARENTS[$key] ?? null) {
            [$fk, $parentKey] = $parent;

            return $query->where(function ($q) use ($user, $key, $fk, $parentKey) {
                $q->whereIn($fk, $this->query($user, $parentKey)->select('id'));
                $key === 'checklist_items' && $q->orWhere('owner_id', $user->id);
                $key === 'probation_reviews' && $user->employee_id && $q->orWhere('reviewer_id', $user->employee_id);
            });
        }
        if ($d['scope'] === 'public') {
            return $this->published($query, $key, $user);
        }
        if ($key === 'approval_delegations' && ! $wide) {
            return $query->where('delegator_id', $user->id);
        }
        if ($d['scope'] === 'none') {
            if (! $this->scope->seesEveryone($user)) {
                in_array($key, self::BRANCH_BOUND, true) && $query->whereIn('branch_id', $this->scope->branchIds($user) ?? []);
                $columns = $this->registry->columns($key);
                if (isset($columns['company_id'])) {
                    $companies = $user->dataScopes()->where('scope_type', 'company')->pluck('scope_id')->push($user->employee?->company_id)->filter();
                    $query->where(fn ($q) => $q->whereIn('company_id', $companies)->orWhereNull('company_id'));
                }
            }

            return $query;
        }
        $column = $d['scope'] === 'id' ? 'id' : ($d['owner'] ?? 'employee_id');
        $me = $user->employee_id;
        $query->where(function (Builder $q) use ($user, $wide, $column, $me, $key) {
            match (true) {
                ! $wide => $q->whereRaw('1 = 0'),
                // An explicit always-true term: an empty group would be dropped and leave only "own records".
                $this->scope->seesEveryone($user) => $q->whereRaw('1 = 1'),
                default => $q->where(fn ($q) => $this->scope->limit($q, $user, $column)),
            };
            $me && $q->orWhere($column, $me);
            if ($me && $key === 'tasks') {
                $q->orWhere('assigned_by_id', $me)->orWhereIn('id', fn ($s) => $s->select('task_id')->from('task_members')->where('employee_id', $me));
            }
            $me && $key === 'tickets' && $q->orWhere('assignee_id', $me);
            $me && $key === 'disciplinary_cases' && $q->orWhere('investigator_id', $me);
        });
        if ($key === 'tickets' && ! $user->allows('field.grievance')) {
            $query->where(fn ($q) => $q->where('is_confidential', false)->orWhere('employee_id', $me)->orWhere('assignee_id', $me));
        }
        if ($key === 'disciplinary_cases') {
            // The subject learns of a case when a show-cause or later step is issued, not while it is being looked into.
            $query->where(fn ($q) => $q->where('employee_id', '!=', $me ?? 0)->orWhereNotIn('stage', ['reported', 'investigation']));
        }

        return $query;
    }

    public function find(User $user, string $key, int $id): Model
    {
        return $this->query($user, $key)->findOrFail($id);
    }

    public function mayCreate(User $user, string $key): bool
    {
        $d = $this->registry->get($key);
        if ($d['readonly'] ?? false) {
            return false;
        }

        if ($key === 'approval_delegations' && $this->isApprover($user)) {
            return true;
        }

        return $this->can($user, $key, 'create') || (($d['self'] ?? null) === 'create' && $user->employee_id !== null);
    }

    public function mayEdit(User $user, string $key, Model $record): bool
    {
        $d = $this->registry->get($key);
        if (($d['readonly'] ?? false) || ($d['noedit'] ?? false)) {
            return false;
        }
        if (isset($d['workflow']) && ! in_array($record->status, ['draft', 'returned'], true)) {
            return false;
        }
        if ($parent = Registry::PARENTS[$key] ?? null) {
            $owner = $this->registry->model($parent[1])::query()->find($record->{$parent[0]});
            if ($key === 'checklist_items' && $record->owner_id === $user->id) {
                return true;
            }
            if ($key === 'probation_reviews' && $record->reviewer_id === $user->employee_id) {
                return true;
            }

            return $owner && $this->mayEdit($user, $parent[1], $owner);
        }
        if ($this->can($user, $key, 'edit') || ($key === 'approval_delegations' && $record->delegator_id === $user->id)) {
            return true;
        }

        return in_array($d['self'] ?? null, ['create', 'edit'], true) && $this->isOwn($user, $key, $record) && $key !== 'recognitions';
    }

    public function isOwn(User $user, string $key, Model $record): bool
    {
        $me = $user->employee_id;
        if ($me === null) {
            return false;
        }
        if ($parent = Registry::PARENTS[$key] ?? null) {
            $owner = $this->registry->model($parent[1])::query()->find($record->{$parent[0]});

            return $owner && $this->isOwn($user, $parent[1], $owner);
        }
        $d = $this->registry->get($key);
        $column = $d['scope'] === 'id' ? 'id' : ($d['owner'] ?? 'employee_id');

        return (int) ($record->getAttributes()[$column] ?? 0) === $me;
    }

    /** Confidential column: visible to its owner and to people holding the field permission. */
    public function mayReadField(User $user, string $key, string $column, ?Model $record = null): bool
    {
        // The person being appraised sees the assessment once it has been approved, not while it is being written.
        if ($record && $key === 'appraisals' && $record->status !== 'approved' && in_array($column, ['manager_comments', 'head_comments', 'increment_percent', 'recommended_designation_id', 'training_recommendation', 'pip_required', 'final_score', 'competency_score'], true) && $this->isOwn($user, $key, $record)) {
            return false;
        }
        $rule = config('hrms.protected_fields')["$key.$column"] ?? config('hrms.protected_fields')["$key.*"] ?? null;

        return $rule === null || $user->allows($rule) || ($record && $this->isOwn($user, $key, $record));
    }

    private function isApprover(User $user): bool
    {
        return $user->hasAnyRole(['management', 'department_head', 'functional_manager', ...config('hrms.privileged_roles')]);
    }

    private function tableBlocked(User $user, string $key): bool
    {
        $rule = config('hrms.protected_fields')["$key.*"] ?? null;

        return $rule !== null && ! $user->allows($rule);
    }

    private function published(Builder $query, string $key, User $user): Builder
    {
        $module = $this->registry->get($key)['module'];
        if ($user->allows("$module.edit")) {
            return $query;
        }
        $e = $user->employee;
        $targeted = fn ($q) => $q->where(fn ($q) => $q->whereNull('branch_ids')->orWhereJsonLength('branch_ids', 0)->orWhereJsonContains('branch_ids', $e?->branch_id))
            ->where(fn ($q) => $q->whereNull('department_ids')->orWhereJsonLength('department_ids', 0)->orWhereJsonContains('department_ids', $e?->department_id));

        return match ($key) {
            'policies' => $targeted($query->where('status', 'published')->where('effective_from', '<=', Clock::today())),
            'announcements' => $targeted($query->where('publish_at', '<=', now())->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))),
            'surveys' => $query->where('status', 'open'),
            'recognitions' => $query->where(fn ($q) => $q->where('is_public', true)->orWhere('employee_id', $user->employee_id)),
            default => $query,
        };
    }
}
