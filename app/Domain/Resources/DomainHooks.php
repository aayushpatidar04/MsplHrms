<?php

namespace App\Domain\Resources;

use App\Domain\Incentives\IncentiveCalculator;
use App\Domain\Leave\LeaveService;
use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Notifications\Outbox;
use App\Domain\Security\ReportingService;
use App\Models\DisciplinaryCase;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\ReportingLine;
use App\Models\Setting;
use App\Models\TaskDependency;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TrainingNomination;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;

/** Business behaviour attached to otherwise ordinary records. */
class DomainHooks
{
    public function __construct(private LifecycleService $lifecycle, private ReportingService $reporting, private LeaveService $leave, private Outbox $outbox) {}

    /** Creation that belongs to a domain service. Null means "insert normally". */
    public function create(string $key, array $data): ?Model
    {
        return match ($key) {
            'reporting_lines' => $this->reportingLine($data),
            'employee_salaries' => $this->lifecycle->reviseSalary(Employee::query()->findOrFail($data['employee_id']), (string) $data['annual_ctc'], $data['effective_from'], $data['reason'] ?? 'Salary revision', $data['salary_structure_id'] ?? null),
            'leave_ledger_entries' => $this->leave->post($data['employee_id'], $data['leave_type_id'], $data['year'], $data['entry_type'], (string) $data['days'], $data['reference'] ?? 'MAN-'.now()->format('YmdHisv'), $data['entry_date'], $data['remarks'] ?? null)
                ?? throw new BusinessRuleException('This reference was already posted.', 'DUPLICATE', 'reference'),
            default => null,
        };
    }

    public function prepare(string $key, array $data, ?Model $record, User $user): array
    {
        $new = $record === null;
        $merged = fn (string $k) => array_key_exists($k, $data) ? $data[$k] : $record?->{$k};
        switch ($key) {
            case 'employees':
                if ($new && empty($data['employee_code'])) {
                    $data['employee_code'] = $this->lifecycle->nextEmployeeCode();
                }
                if (! $new) {
                    $units = array_intersect_key($data, array_flip(['branch_id', 'department_id', 'job_function_id', 'designation_id', 'grade_id', 'cost_centre_id']));
                    if (array_filter($units, fn ($v, $k) => (int) $v !== (int) $record->{$k}, ARRAY_FILTER_USE_BOTH)) {
                        $this->reporting->assign($record, $units, Clock::today(), 'Edited in employee master');
                    }
                    if (isset($data['status'])) {
                        $this->reporting->changeStatus($record, $data['status']);
                        unset($data['status']);
                    }
                }
                break;
            case 'tickets':
                if ($new) {
                    $category = TicketCategory::query()->findOrFail($data['ticket_category_id']);
                    $data += ['ticket_number' => 'T'.now()->format('ym').str_pad((string) (((int) Ticket::query()->max('id')) + 1), 5, '0', STR_PAD_LEFT), 'is_confidential' => $category->is_confidential, 'assignee_id' => $category->default_assignee_id,
                        'due_at' => now()->addHours($category->tat_hours), 'status' => 'open'];
                }
                break;
            case 'disciplinary_cases':
                $new && $data += ['case_number' => 'DC'.now()->format('Y').'-'.str_pad((string) (((int) DisciplinaryCase::query()->max('id')) + 1), 4, '0', STR_PAD_LEFT), 'reported_by_id' => $user->employee_id];
                break;
            case 'tasks':
                $new && $data += ['assigned_by_id' => $user->employee_id];
                if (($data['status'] ?? null) === 'completed' && $record?->status !== 'completed') {
                    $open = $record ? TaskDependency::query()->where('task_id', $record->id)->whereHas('dependsOn', fn ($q) => $q->whereNotIn('status', ['completed', 'verified', 'cancelled']))->count() : 0;
                    if ($open) {
                        throw new BusinessRuleException("$open task(s) this depends on are still open.", 'TASK_BLOCKED', 'status');
                    }
                    if ($record && $record->due_date->toDateString() < Clock::today() && ! $merged('delay_reason')) {
                        throw new BusinessRuleException('This task is overdue. Give the reason for the delay.', 'DELAY_REASON', 'delay_reason');
                    }
                    $data['completed_at'] = now();
                    $data['progress'] = 100;
                }
                if (($data['status'] ?? null) === 'verified') {
                    throw new BusinessRuleException('Use the Verify action.', 'TASK_VERIFY', 'status');
                }
                break;
            case 'expense_items':
                $category = ExpenseCategory::query()->findOrFail($merged('expense_category_id'));
                if ($category->is_per_km) {
                    if (! $merged('kilometres')) {
                        throw new BusinessRuleException('Enter the kilometres travelled.', 'KM_REQUIRED', 'kilometres');
                    }
                    $data['amount'] = Dec::round(Dec::of($merged('kilometres'))->multipliedBy($category->rate_per_km));
                } elseif ($merged('amount') === null || Dec::of($merged('amount'))->isLessThanOrEqualTo(0)) {
                    throw new BusinessRuleException('Enter the amount.', 'AMOUNT', 'amount');
                }
                $claim = ExpenseClaim::query()->findOrFail($merged('expense_claim_id'));
                $date = $merged('expense_date');
                $data['fingerprint'] = hash('sha256', implode('|', [$claim->employee_id, $category->id, is_string($date) ? $date : $date?->toDateString(), Dec::round($data['amount'] ?? $merged('amount')), strtolower(trim((string) $merged('bill_number')))]));
                break;
            case 'employee_documents':
                if ($new) {
                    $previous = EmployeeDocument::query()->where(['employee_id' => $data['employee_id'], 'document_category_id' => $data['document_category_id'], 'is_current' => true])->orderByDesc('version')->first();
                    $data += ['version' => ($previous?->version ?? 0) + 1, 'previous_id' => $previous?->id, 'is_current' => true];
                    $previous?->update(['is_current' => false]);
                }
                break;
            case 'employee_bank_accounts':
                $data += ['verified_at' => null, 'verified_by' => null];
                break;
            case 'statutory_rules':
                // Any change must be confirmed again before payroll can be approved with it.
                $data['verified_at'] = $data['verified_by'] = null;
                break;
            case 'checklist_items':
                if (($data['status'] ?? null) === 'completed' && $record?->status !== 'completed') {
                    if ($merged('requires_evidence') && ! $merged('evidence_path')) {
                        throw new BusinessRuleException('Attach completion evidence first.', 'EVIDENCE', 'evidence_path');
                    }
                    $data += ['completed_at' => now(), 'completed_by' => $user->id];
                }
                break;
            case 'probation_reviews':
                ($data['recommendation'] ?? null) && ! $record?->submitted_at && $data['submitted_at'] = now();
                break;
            case 'interview_panelists':
                ($data['recommendation'] ?? null) && $data['submitted_at'] = now();
                break;
            case 'training_nominations':
                if ($new) {
                    $session = TrainingSession::query()->findOrFail($data['training_session_id']);
                    if (TrainingNomination::query()->where('training_session_id', $session->id)->whereNotIn('status', ['rejected', 'cancelled'])->count() >= $session->capacity) {
                        throw new BusinessRuleException('This session is full.', 'SESSION_FULL', 'training_session_id');
                    }
                }
                break;
            case 'workflow_steps':
                $definition = $merged('workflow_definition_id');
                if (WorkflowInstance::query()->where('workflow_definition_id', $definition)->exists()) {
                    throw new BusinessRuleException('This workflow version has been used. Create a new version to change its steps.', 'WORKFLOW_IN_USE');
                }
                break;
            case 'announcements': $new && $data += ['created_by_id' => $user->employee_id];
                break;
            case 'recognitions': $new && $data += ['given_by_id' => $user->employee_id];
                break;
            case 'temporary_permissions':
                $target = User::query()->findOrFail($merged('user_id'));
                if ($target->id === $user->id) {
                    throw new BusinessRuleException('You cannot grant yourself access.', 'SELF_GRANT', 'user_id');
                }
                if (! Permission::query()->where('name', $merged('permission'))->exists() || (! $user->hasRole('system_admin') && ! $user->allows($merged('permission')))) {
                    throw new BusinessRuleException('You can only grant an existing permission that you hold yourself.', 'GRANT', 'permission');
                }
                $data['granted_by'] = $user->id;
                break;
            case 'approval_delegations':
                if (! $user->allows('access.edit')) {
                    $data['delegator_id'] = $user->id;
                }
                if ((int) $merged('delegate_id') === (int) ($data['delegator_id'] ?? $merged('delegator_id'))) {
                    throw new BusinessRuleException('Choose someone else as the delegate.', 'DELEGATE', 'delegate_id');
                }
                break;
            case 'manpower_requisitions': $new && $data += ['requested_by_id' => $user->employee_id];
                break;
            case 'report_schedules': $new && $data += ['created_by_id' => $user->id];
                break;
        }

        return $data;
    }

    public function saved(string $key, Model $m, bool $created): void
    {
        switch ($key) {
            case 'employees': $created && $this->lifecycle->onEmployeeCreated($m);
                break;
            case 'probations': $this->lifecycle->scheduleReviews($m);
                break;
            case 'expense_items':
                $claim = $m->expenseClaim;
                $claim->forceFill(['total_amount' => Dec::round(Dec::sum($claim->expenseItems()->pluck('amount')))])->save();
                break;
            case 'kpi_template_items':
                $total = Dec::sum($m->kpiTemplate->items()->pluck('weightage'));
                if ($total->isGreaterThan(100)) {
                    throw new BusinessRuleException("Total weightage would be {$total}%. It must be exactly 100%.", 'KPI_WEIGHTAGE', 'weightage');
                }
                break;
            case 'kpi_rating_bands': $this->checkSlabs($m->kpiRatingScheme->kpiRatingBands()->get(['min_score', 'max_score'])->toArray(), 'min_score', 'max_score', 'min_score');
                break;
            case 'incentive_slabs': $this->checkSlabs($m->incentiveScheme->incentiveSlabs()->get(['min_value', 'max_value'])->toArray(), 'min_value', 'max_value', 'min_value');
                break;
            case 'tasks':
                if ($created) {
                    $this->outbox->notify('task.assigned', [$m->owner?->user?->id], ['title' => $m->title, 'date' => $m->due_date->format('d/m/Y')], "/r/tasks/$m->id", 'tasks', $m->id);
                } elseif ($m->wasChanged('status') && $m->status === 'completed') {
                    $this->nextRecurrence($m);
                }
                $this->outbox->changed('tasks', 'tasks', $m->id, $m->owner_id);
                break;
            case 'tickets':
                $created && $this->outbox->notify('ticket.assigned', [$m->assignee?->user?->id], ['number' => $m->ticket_number, 'subject' => $m->is_confidential ? 'Confidential request' : $m->subject], "/r/tickets/$m->id", 'tickets', $m->id);
                break;
            case 'checklist_items': $this->lifecycle->completeChecklistIfDone($m->checklist);
                break;
            case 'interview_panelists': $created && $this->outbox->notify('interview.scheduled', [$m->employee?->user?->id], ['date' => Clock::local($m->interview->scheduled_at)->format('d/m/Y H:i'), 'round' => $m->interview->round], "/r/interviews/$m->interview_id", 'interviews', $m->interview_id);
                break;
            case 'appraisals': $this->lifecycle->scoreAppraisal($m);
                break;
            case 'appraisal_scores': $this->lifecycle->scoreAppraisal($m->appraisal);
                break;
            case 'announcements': $created && $m->publish_at->lte(now()->addMinute()) && $this->outbox->notify('announcement.published', $this->audience($m), ['title' => $m->title], "/r/announcements/$m->id", 'announcements', $m->id);
                break;
            case 'recognitions': $created && $this->outbox->notify('recognition.received', [$m->employee?->user?->id], ['title' => $m->title], "/r/recognitions/$m->id", 'recognitions', $m->id);
                break;
            case 'notification_templates': Cache::forget("hrms.templates.$m->event");
                break;
            case 'field_visits': $this->outbox->changed('field', 'field_visits', $m->id, $m->employee_id);
                break;
        }
        $m instanceof Setting && Cache::forget('hrms.settings');
    }

    /** @return list<int> user ids an announcement or policy is addressed to */
    public function audience(Model $m): array
    {
        return User::query()->where('is_active', true)->whereHas('employee', fn ($q) => $q->working()
            ->when($m->branch_ids, fn ($q, $ids) => $q->whereIn('branch_id', $ids))->when($m->department_ids, fn ($q, $ids) => $q->whereIn('department_id', $ids)))->pluck('id')->all();
    }

    private function reportingLine(array $d): ReportingLine
    {
        $employee = Employee::query()->findOrFail($d['employee_id']);
        $this->reporting->setManager($employee, $d['manager_id'], $d['effective_from'], $d['type'], $d['effective_to'] ?? null, $d['reason'] ?? null);

        return ReportingLine::query()->where('employee_id', $employee->id)->where('manager_id', $d['manager_id'])->latest('id')->firstOrFail();
    }

    private function checkSlabs(array $slabs, string $min, string $max, string $field): void
    {
        // Gaps are allowed while someone is still typing slabs in; overlaps never are.
        $problem = IncentiveCalculator::slabProblem($slabs, $min, $max);
        if ($problem && ! str_starts_with($problem, 'Nothing')) {
            throw new BusinessRuleException($problem, 'SLABS', $field);
        }
    }

    private function nextRecurrence(Model $task): void
    {
        if ($task->recurrence === 'none') {
            return;
        }
        $shift = fn ($d) => $d ? match ($task->recurrence) {
            'daily' => $d->addDay(), 'weekly' => $d->addWeek(), default => $d->addMonthNoOverflow(),
        } : null;
        $task->newQuery()->create($task->only(['title', 'description', 'owner_id', 'assigned_by_id', 'department_id', 'priority', 'recurrence']) + ['start_date' => $shift($task->start_date), 'due_date' => $shift($task->due_date), 'parent_task_id' => $task->parent_task_id ?? $task->id]);
    }
}
