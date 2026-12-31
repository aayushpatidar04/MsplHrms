<?php

namespace App\Domain\Resources;

use App\Domain\Security\DataScope;
use App\Domain\Workflow\WorkflowEngine;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Shared by the web screens and the REST API so both obey exactly the same rules. */
class ResourceService
{
    public function __construct(private Registry $registry, private Access $access, private DomainHooks $hooks, private DataScope $scope, private WorkflowEngine $workflow) {}

    public function meta(User $user, string $key): array
    {
        $d = $this->registry->get($key);

        return [
            'key' => $key, 'label' => $d['label'], 'module' => $d['module'], 'workflow' => $d['workflow'] ?? null,
            'columns' => array_values(array_map(fn ($c) => $this->registry->describe($key, $c), array_filter($d['list'], fn ($c) => ! in_array($this->registry->columns($key)[$c]['type'] ?? '', ['secret', 'longtext'], true)))),
            'filters' => array_values(array_map(fn ($c) => $this->registry->describe($key, $c), array_filter($d['list'], fn ($c) => in_array($this->registry->columns($key)[$c]['type'] ?? '', ['enum', 'relation', 'boolean', 'date'], true) || $c === 'status' || $c === 'month'))),
            'can' => ['create' => $this->access->mayCreate($user, $key), 'export' => $this->access->can($user, $key, 'export'), 'import' => $this->access->can($user, $key, 'import') && $this->access->mayCreate($user, $key)],
        ];
    }

    public function filtered(User $user, string $key, array $input): Builder
    {
        $d = $this->registry->get($key);
        $columns = $this->registry->columns($key);
        $query = $this->access->query($user, $key);
        if ($q = trim((string) ($input['q'] ?? ''))) {
            $search = $d['search'] ?? array_filter(['name', 'title', 'code', 'subject'], fn ($c) => isset($columns[$c]));
            $query->where(function ($w) use ($q, $search, $columns) {
                foreach ($search as $c) {
                    $w->orWhere($c, 'like', '%'.addcslashes($q, '%_\\').'%');
                }
                if (isset($columns['employee_id'])) {
                    $w->orWhereHas('employee', fn ($e) => $e->where('employee_code', 'like', "$q%")->orWhereRaw("concat(first_name, ' ', coalesce(last_name, '')) like ?", ['%'.addcslashes($q, '%_\\').'%']));
                }
            });
        }
        foreach ((array) ($input['filter'] ?? []) as $column => $value) {
            if (! isset($columns[$column]) || $value === null || $value === '' || $columns[$column]['type'] === 'secret' || ! $this->access->mayReadField($user, $key, $column)) {
                continue;
            }
            if (is_array($value)) {
                ($value['from'] ?? null) && $query->where($column, '>=', $value['from']);
                ($value['to'] ?? null) && $query->where($column, '<=', $value['to']);
            } else {
                $query->where($column, $value);
            }
        }
        // Company / branch / department selectors in the top bar.
        foreach (['company_id', 'branch_id', 'department_id'] as $unit) {
            if ($value = $input[$unit] ?? null) {
                isset($columns[$unit]) ? $query->where($unit, $value) : (isset($columns['employee_id']) && $query->whereHas('employee', fn ($e) => $e->where($unit, $value)));
            }
        }
        $sort = (string) ($input['sort'] ?? $d['order'] ?? '-id');
        $name = ltrim($sort, '-');
        if ((isset($columns[$name]) && $columns[$name]['type'] !== 'secret' && $this->access->mayReadField($user, $key, $name)) || in_array($name, ['id', 'created_at'], true)) {
            $query->orderBy($name, str_starts_with($sort, '-') ? 'desc' : 'asc');
        }

        return $query->orderByDesc('id');
    }

    public function page(User $user, string $key, array $input): LengthAwarePaginator
    {
        $list = $this->registry->get($key)['list'];
        $page = $this->filtered($user, $key, $input)->with($this->relations($key, $list))->paginate(min(100, max(10, (int) ($input['per_page'] ?? 20))))->withQueryString();

        return $page->through(fn ($m) => $this->row($user, $key, $m, $list));
    }

    /** @return array<string, mixed> values plus readable labels for relations */
    public function row(User $user, string $key, Model $m, array $columns): array
    {
        $row = ['id' => $m->getKey()];
        $schema = $this->registry->columns($key);
        foreach ($columns as $c) {
            $type = $schema[$c]['type'] ?? null;
            if (! $this->access->mayReadField($user, $key, $c, $m)) {
                $row[$c] = null;
                $row['_hidden'][] = $c;

                continue;
            }
            if ($type === 'relation') {
                $related = $m->{$this->registry->relation($c, $key)};
                $row[$c] = $related ? ['id' => $related->getKey(), 'label' => $related->label()] : null;
            } elseif ($type === 'secret') {
                $value = (string) $m->{$c};
                $row[$c] = $value === '' ? null : str_repeat('•', max(0, strlen($value) - 4)).substr($value, -4);
            } elseif (str_ends_with($c, '_path') || ($c === 'path' && $key === 'employee_documents')) {
                $row[$c] = $m->{$c} ? ['url' => route('files.record', [$key, $m->getKey(), $c], false), 'name' => basename($m->original_name ?? $m->{$c})] : null;
            } else {
                $row[$c] = $m->attributesToArray()[$c] ?? null;
            }
        }

        return $row;
    }

    public function show(User $user, string $key, Model $m): array
    {
        $names = array_keys($this->registry->columns($key));
        $m->loadMissing($this->relations($key, $names));
        $instance = WorkflowInstance::query()->with(['tasks.assignee', 'tasks.workflowStep'])->where('subject_type', $key)->where('subject_id', $m->getKey())->latest('id')->first();

        return [
            'record' => $this->row($user, $key, $m, [...$names, 'created_at', 'updated_at']), 'title' => $this->title($key, $m),
            'columns' => array_map(fn ($c) => $this->registry->describe($key, $c), $names),
            'can' => ['edit' => $this->access->mayEdit($user, $key, $m), 'submit' => $this->maySubmit($user, $key, $m), 'withdraw' => $instance?->isOpen() && $instance->initiator_id === $user->id,
                'deactivate' => array_key_exists('is_active', $m->getAttributes()) && $m->is_active && $this->access->can($user, $key, 'deactivate'),
                'cancel_leave' => $key === 'leave_requests' && $m->status === 'approved' && $this->access->can($user, $key, 'cancel')],
            'actions' => app(RecordActions::class)->available($user, $key, $m),
            'workflow' => $instance ? ['id' => $instance->id, 'status' => $instance->status, 'steps' => $instance->tasks->whereNotIn('status', ['skipped'])->map(fn ($t) => ['id' => $t->id, 'step' => $t->workflowStep->name, 'assignee' => $t->assignee->name, 'assignee_id' => $t->assignee_id, 'status' => $t->status, 'comments' => $t->comments, 'acted_at' => $t->acted_at, 'due_at' => $t->due_at])->values(),
                'history' => $instance->workflowActions()->with('user')->orderBy('id')->get()->map(fn ($a) => ['action' => $a->action, 'by' => $a->user?->name ?? 'System', 'at' => $a->created_at, 'comments' => $a->comments])] : null,
            'comments' => Comment::query()->with('user')->where('subject_type', $key)->where('subject_id', $m->getKey())->orderBy('id')->get()->map(fn ($c) => ['id' => $c->id, 'by' => $c->user->name, 'body' => $c->body, 'at' => $c->created_at]),
            'attachments' => Attachment::query()->where('subject_type', $key)->where('subject_id', $m->getKey())->get()->map(fn ($a) => ['id' => $a->id, 'name' => $a->original_name, 'size' => $a->size, 'url' => route('files.attachment', $a->id, false)]),
        ];
    }

    private function title(string $key, Model $m): string
    {
        $label = $m->label();
        if (! str_ends_with($label, ' #'.$m->getKey())) {
            return $label;
        }
        $who = isset($this->registry->columns($key)['employee_id']) ? $m->getRelationValue('employee')?->full_name : null;

        return Str::singular($this->registry->get($key)['label']).($who ? ": $who" : ' '.$m->getKey());
    }

    /** @return list<array> fields this person may fill for this record */
    public function form(User $user, string $key, ?Model $m = null): array
    {
        $allowed = $this->allowedFields($user, $key, $m);

        // People raising something for themselves are not asked who they are.
        if (! $m && $user->employee_id && ! $this->access->can($user, $key, 'create') && ! isset(Registry::PARENTS[$key])) {
            $allowed = array_diff($allowed, [$this->registry->get($key)['owner'] ?? 'employee_id']);
        }

        return array_values(array_filter($this->registry->fields($key), fn ($f) => in_array($f['name'], $allowed, true)));
    }

    public function save(User $user, string $key, array $input, ?Model $record = null): Model
    {
        $isCreate = $record === null;
        $isCreate ? abort_unless($this->access->mayCreate($user, $key), 403) : abort_unless($this->access->mayEdit($user, $key, $record), 403);
        $columns = $this->registry->columns($key);
        $employeeColumn = $this->registry->get($key)['owner'] ?? 'employee_id';
        $full = $this->access->can($user, $key, $isCreate ? 'create' : 'edit');
        if ($isCreate && isset($columns[$employeeColumn]) && $user->employee_id && (! $full || empty($input[$employeeColumn]))) {
            $input[$employeeColumn] = $user->employee_id;
        }
        $allowed = $this->allowedFields($user, $key, $record, (int) ($input[$employeeColumn] ?? 0));
        $rules = array_intersect_key($this->registry->rules($key, ! $isCreate), array_flip($allowed));
        if ($key === 'employees') {
            $rules['employee_code'] = ['nullable', 'string', 'max:30', 'unique:employees,employee_code'.($record ? ",$record->id" : '')];
        }
        $labels = collect($allowed)->mapWithKeys(fn ($n) => [$n => strtolower($this->registry->label($n))])->all();
        $data = Validator::make(array_map(fn ($v) => $v === '' ? null : $v, $input), $rules, [], $labels)->validate();
        $data = array_filter($data, fn ($v, $k) => ! ($v === null && isset($columns[$k]['default'])), ARRAY_FILTER_USE_BOTH);

        $this->checkOwnership($user, $key, $data, $record, $employeeColumn, $full);
        foreach ($data as $name => $value) {
            if ($value instanceof UploadedFile) {
                $data[$name] = $value->storeAs("records/$key", Str::uuid().'.'.$value->extension(), 'local');
                isset($columns['original_name']) && $data['original_name'] = Str::limit(basename($value->getClientOriginalName()), 200, '');
            } elseif ($this->registry->describe($key, $name)['type'] === 'file') {
                unset($data[$name]);
            }
        }

        return DB::transaction(function () use ($user, $key, $data, $record, $isCreate) {
            try {
                if ($isCreate && $made = $this->hooks->create($key, $data)) {
                    return $made;
                }
                $data = $this->hooks->prepare($key, $data, $record, $user);
                $record ??= new ($this->registry->model($key));
                $record->fill($data)->save();
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleException('A record with these details already exists.', 'DUPLICATE', array_key_first($data) ?? 'form');
            }
            $this->hooks->saved($key, $record->refresh(), $isCreate);
            $this->scope->forget();

            return $record;
        });
    }

    public function submit(User $user, string $key, Model $m): WorkflowInstance
    {
        abort_unless($this->maySubmit($user, $key, $m), 403);

        return $this->workflow->submit($m, $this->registry->get($key)['workflow'], $user);
    }

    public function maySubmit(User $user, string $key, Model $m): bool
    {
        return isset($this->registry->get($key)['workflow']) && in_array($m->status, ['draft', 'returned'], true) && ($this->access->mayEdit($user, $key, $m) || $this->access->can($user, $key, 'create') || $this->access->isOwn($user, $key, $m) && isset($this->registry->get($key)['self']));
    }

    /** Type-ahead for relation fields, restricted to what the user can already see. */
    public function lookup(User $user, string $table, string $q, ?int $id = null): array
    {
        if ($table === 'users') {
            $query = User::query()->where('is_active', true)->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('email', 'like', "$q%"));
        } elseif ($table === 'employees') {
            // Colleague names are not confidential inside the company; everything else about them is.
            $query = Employee::query()->when(! $this->scope->seesEveryone($user), fn ($w) => $w->where('company_id', $user->employee?->company_id))
                ->where(fn ($w) => $w->where('employee_code', 'like', "$q%")->orWhereRaw("concat(first_name, ' ', coalesce(last_name, '')) like ?", ["%$q%"]));
        } else {
            $columns = $this->registry->columns($table);
            abort_if($columns === [], 404);
            $names = array_filter(['name', 'title', 'code', 'subject'], fn ($c) => isset($columns[$c]) && $columns[$c]['type'] !== 'secret');
            $query = $this->registry->has($table) && ! in_array($this->registry->get($table)['scope'], ['public'], true) && $names === [] ? $this->access->query($user, $table) : $this->registry->model($table)::query();
            if (config("hrms.protected_fields.$table.*") || in_array($table, ['disciplinary_cases', 'tickets', 'candidates', 'job_applications'], true)) {
                $query = $this->access->query($user, $table);
            }
            $names && $q !== '' && $query->where(function ($w) use ($names, $q) {
                foreach ($names as $n) {
                    $w->orWhere($n, 'like', "%$q%");
                }
            });
            isset($columns['is_active']) && ! $id && $query->where('is_active', true);
        }
        $id && $query->whereKey($id);

        return $query->limit(30)->get()->map(fn ($m) => ['id' => $m->getKey(), 'label' => $m->label()])->all();
    }

    /** @param list<string> $columns @return list<string> */
    public function relations(string $key, array $columns): array
    {
        return array_values(array_map(fn ($c) => $this->registry->relation($c, $key), array_filter($columns, fn ($c) => ($this->registry->columns($key)[$c]['type'] ?? '') === 'relation')));
    }

    /** @return list<string> */
    private function allowedFields(User $user, string $key, ?Model $m, int $forEmployee = 0): array
    {
        $names = array_column($this->registry->fields($key), 'name');
        $own = $m ? $this->access->isOwn($user, $key, $m) : ($user->employee_id !== null && ($forEmployee === $user->employee_id || ! $this->access->can($user, $key, 'create')));
        $self = config("hrms.self_fields.$key");
        if ($own && $self !== null) {
            return array_values(array_intersect($names, $m ? $self : [...$self, $this->registry->get($key)['owner'] ?? 'employee_id']));
        }

        return array_values(array_filter($names, fn ($n) => $own || $this->access->mayReadField($user, $key, $n, $m)));
    }

    private function checkOwnership(User $user, string $key, array $data, ?Model $record, string $column, bool $full): void
    {
        $target = $data[$column] ?? $record?->{$column};
        if ($target !== null && isset($this->registry->columns($key)[$column])) {
            if ((int) $target === $user->employee_id && in_array($key, config('hrms.no_self_service'), true)) {
                throw new BusinessRuleException('You cannot create or change this for yourself.', 'MAKER_CHECKER', $column);
            }
            $selfAllowed = (int) $target === $user->employee_id;
            // Managers may assign tasks and thank colleagues only within their reach or, for recognition, anywhere.
            if (! $selfAllowed && $key !== 'recognitions' && ! $this->scope->canSeeEmployee($user, (int) $target) && ! ($record && ! $full)) {
                abort(403, 'This employee is outside your access.');
            }
        }
        if ($parent = Registry::PARENTS[$key] ?? null) {
            $parentId = $data[$parent[0]] ?? $record?->{$parent[0]};
            $owner = $this->access->find($user, $parent[1], (int) $parentId);
            $special = $record && ($key === 'checklist_items' || $key === 'probation_reviews');
            abort_unless($special || $this->access->mayEdit($user, $parent[1], $owner) || ($this->access->isOwn($user, $parent[1], $owner) && $key === 'appraisal_scores'), 403);
        }
        foreach (['branch_id'] as $unit) {
            $ids = $this->scope->branchIds($user);
            if ($ids !== null && isset($data[$unit]) && $this->registry->get($key)['scope'] === 'none' && ! in_array((int) $data[$unit], $ids, true)) {
                abort(403, 'This branch is outside your access.');
            }
        }
    }
}
