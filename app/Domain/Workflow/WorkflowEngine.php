<?php

namespace App\Domain\Workflow;

use App\Contracts\WorkflowEffect;
use App\Domain\Notifications\Outbox;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkflowAction;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Models\WorkflowTask;
use App\Support\BusinessRuleException;
use App\Support\Dec;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * One approval engine for every module. Definitions are versioned rows; an instance keeps the
 * definition it started with, so editing a workflow never changes requests already in flight.
 */
class WorkflowEngine
{
    public function __construct(private ApproverResolver $approvers, private Outbox $outbox) {}

    public function submit(Model $subject, string $requestType, User $initiator): WorkflowInstance
    {
        return DB::transaction(function () use ($subject, $requestType, $initiator) {
            $subject = $subject->newQuery()->lockForUpdate()->findOrFail($subject->getKey());
            if (! in_array($subject->getAttribute('status'), ['draft', 'returned', 'open', 'calculated', 'verified'], true)) {
                throw new BusinessRuleException('This request has already been submitted.', 'ALREADY_SUBMITTED');
            }
            $facts = $this->effect($requestType)->submitting($subject) + ['title' => null, 'amount' => null, 'days' => null, 'employee_id' => $subject->getAttribute('employee_id')];
            $employee = $facts['employee_id'] ? Employee::query()->find($facts['employee_id']) : null;
            $definition = $this->match($requestType, $employee, $facts['amount'], $facts['days']);
            $instance = WorkflowInstance::query()->create([
                'workflow_definition_id' => $definition->id, 'request_type' => $requestType, 'subject_type' => $subject->getTable(), 'subject_id' => $subject->getKey(),
                'employee_id' => $employee?->id, 'initiator_id' => $initiator->id, 'title' => $facts['title'] ?? config("hrms.workflows.$requestType.1"),
                'amount' => $facts['amount'], 'days' => $facts['days'], 'status' => 'pending_approval', 'current_sequence' => 0, 'submitted_at' => now(),
            ]);
            $this->log($instance, null, $initiator->id, 'submit', $subject->getAttribute('status'), 'pending_approval');
            $subject->forceFill(['status' => 'pending_approval'])->save();
            $this->advance($instance, $subject);

            return $instance->refresh();
        }, 3);
    }

    /** Decide a task. Locks the instance so two approvers can never both act on the same step. */
    public function act(WorkflowTask $task, User $user, string $action, ?string $comments = null): WorkflowInstance
    {
        return DB::transaction(function () use ($task, $user, $action, $comments) {
            $instance = WorkflowInstance::query()->lockForUpdate()->findOrFail($task->workflow_instance_id);
            $task = WorkflowTask::query()->lockForUpdate()->findOrFail($task->id);
            if ($task->assignee_id !== $user->id) {
                throw new BusinessRuleException('This approval is assigned to someone else.', 'NOT_ASSIGNED');
            }
            if ($task->status !== 'pending' || ! $instance->isOpen()) {
                throw new BusinessRuleException('This request has already been decided.', 'ALREADY_DECIDED');
            }
            if (($user->id === $instance->initiator_id && ! $task->workflowStep->is_final_processing) || ($instance->employee_id && $user->employee_id === $instance->employee_id)) {
                throw new BusinessRuleException('You cannot approve your own request.', 'SELF_APPROVAL');
            }
            if (in_array($action, ['reject', 'return', 'clarify'], true) && trim((string) $comments) === '') {
                throw new BusinessRuleException('Please give a reason.', 'COMMENT_REQUIRED', 'comments');
            }
            $subject = $instance->subject()->lockForUpdate()->firstOrFail();
            if ($action === 'clarify') {
                $this->log($instance, $task->id, $user->id, 'clarify', $instance->status, $instance->status, $comments);
                $this->outbox->notify('workflow.clarification', [$instance->initiator_id], ['title' => $instance->title, 'comments' => $comments], $this->link($instance), $instance->subject_type, $instance->subject_id);

                return $instance;
            }
            $task->update(['status' => ['approve' => 'approved', 'reject' => 'rejected', 'return' => 'returned'][$action], 'acted_at' => now(), 'comments' => $comments]);
            $final = $task->workflowStep->is_final_processing;
            $this->log($instance, $task->id, $user->id, $action === 'approve' && $final ? 'complete' : $action, $instance->status, null, $comments);

            if ($action === 'approve') {
                $pending = $instance->tasks()->where('sequence', $task->sequence)->where('status', 'pending')->with('workflowStep')->get();
                // Any one assignee satisfies a step unless it requires all; parallel steps share a sequence and must all finish.
                $sameStep = $pending->where('workflow_step_id', $task->workflow_step_id);
                if (! $task->workflowStep->require_all && $sameStep->isNotEmpty()) {
                    WorkflowTask::query()->whereKey($sameStep->modelKeys())->update(['status' => 'skipped', 'acted_at' => now()]);
                    $pending = $pending->diff($sameStep);
                }
                $instance->increment('record_version');
                if ($pending->isEmpty()) {
                    $this->advance($instance, $subject);
                }
            } else {
                $this->close($instance, $subject, $action === 'reject' ? 'rejected' : 'returned', $comments);
            }
            $this->outbox->changed('approvals', $instance->subject_type, $instance->subject_id, $instance->employee_id, [$user->id, $instance->initiator_id]);

            return $instance->refresh();
        }, 3);
    }

    /** The requester withdraws, or an administrator cancels. */
    public function withdraw(WorkflowInstance $instance, User $user, string $action = 'withdraw', ?string $comments = null): void
    {
        DB::transaction(function () use ($instance, $user, $action, $comments) {
            $instance = WorkflowInstance::query()->lockForUpdate()->findOrFail($instance->id);
            if (! $instance->isOpen()) {
                throw new BusinessRuleException('Only a pending request can be withdrawn.', 'NOT_PENDING');
            }
            $this->log($instance, null, $user->id, $action, $instance->status, 'cancelled', $comments);
            $this->close($instance, $instance->subject()->lockForUpdate()->firstOrFail(), 'cancelled', $comments);
        }, 3);
    }

    public function reassign(WorkflowTask $task, int $toUserId, ?int $byUserId, string $action = 'delegate', ?string $comments = null): void
    {
        DB::transaction(function () use ($task, $toUserId, $byUserId, $action, $comments) {
            $instance = WorkflowInstance::query()->lockForUpdate()->findOrFail($task->workflow_instance_id);
            $task = WorkflowTask::query()->lockForUpdate()->findOrFail($task->id);
            if ($task->status !== 'pending') {
                throw new BusinessRuleException('This request has already been decided.', 'ALREADY_DECIDED');
            }
            if ($toUserId === $instance->initiator_id || User::query()->find($toUserId)?->employee_id === ($instance->employee_id ?? -1)) {
                throw new BusinessRuleException('A request cannot be delegated to the person who raised it.', 'SELF_APPROVAL');
            }
            $task->update(['status' => 'reassigned', 'acted_at' => now(), 'comments' => $comments]);
            $this->log($instance, $task->id, $byUserId, $action, $instance->status, $instance->status, $comments);
            $this->assign($instance, $task->workflowStep, [$toUserId], $task->original_assignee_id ?? $task->assignee_id);
        }, 3);
    }

    /** Called every few minutes: reminds at half the deadline, escalates after it. */
    public function chaseDeadlines(): array
    {
        $count = ['reminded' => 0, 'escalated' => 0];
        $tasks = WorkflowTask::query()->where('status', 'pending')->whereNotNull('due_at')->with(['workflowStep', 'workflowInstance.employee.user'])->get();
        foreach ($tasks as $task) {
            $instance = $task->workflowInstance;
            if (now()->gte($task->due_at) && ! $task->escalated_at) {
                DB::transaction(function () use ($task, $instance) {
                    $step = $task->workflowStep;
                    $to = $this->approvers->resolve($step->escalate_to_type ?: 'second_level_manager', $step->escalate_to_value, $instance);
                    $to = array_values(array_diff($to, [$task->assignee_id]));
                    $task->update(['escalated_at' => now()]);
                    $instance->update(['status' => $instance->status === 'processing' ? 'processing' : 'escalated']);
                    $this->log($instance, $task->id, null, 'escalate', 'pending_approval', $instance->status, 'Deadline passed');
                    if ($to !== []) {
                        $this->assign($instance, $step, $to, $task->assignee_id, true);
                    }
                    $this->outbox->notify('workflow.escalated', [...$to, $task->assignee_id], ['title' => $instance->title], '/approvals', $instance->subject_type, $instance->subject_id);
                });
                $count['escalated']++;
            } elseif (! $task->reminded_at && ! $task->escalated_at && now()->gte($task->created_at->addSeconds((int) ($task->created_at->diffInSeconds($task->due_at) / 2)))) {
                $task->update(['reminded_at' => now()]);
                $this->outbox->notify('workflow.reminder', [$task->assignee_id], ['title' => $instance->title], '/approvals', $instance->subject_type, $instance->subject_id);
                $count['reminded']++;
            }
        }

        return $count;
    }

    public function match(string $requestType, ?Employee $employee, ?string $amount = null, ?string $days = null): WorkflowDefinition
    {
        $definitions = WorkflowDefinition::query()->where('request_type', $requestType)->where('is_active', true)->get()
            ->filter(function ($d) use ($employee, $amount, $days) {
                foreach (['company_id', 'branch_id', 'department_id', 'designation_id', 'grade_id', 'hierarchy_level'] as $column) {
                    if ($d->{$column} !== null && $d->{$column} !== $employee?->{$column}) {
                        return false;
                    }
                }

                return $this->between($amount, $d->min_amount, $d->max_amount) && $this->between($days, $d->min_days, $d->max_days);
            })
            ->sortByDesc(fn ($d) => [$d->priority, $d->version]);

        return $definitions->first() ?? throw new BusinessRuleException("No active approval workflow is configured for this request ($requestType).", 'NO_WORKFLOW');
    }

    public function effect(string $requestType): WorkflowEffect
    {
        return app(config("hrms_effects.$requestType"));
    }

    public function link(WorkflowInstance $instance): string
    {
        return $instance->subject_type === 'payroll_periods' ? "/payroll/$instance->subject_id" : "/r/$instance->subject_type/$instance->subject_id";
    }

    private function advance(WorkflowInstance $instance, Model $subject): void
    {
        while (true) {
            /** @var Collection<int, WorkflowStep> $steps */
            $next = WorkflowStep::query()->where('workflow_definition_id', $instance->workflow_definition_id)->where('sequence', '>', $instance->current_sequence)->min('sequence');
            if ($next === null) {
                $this->close($instance, $subject, 'completed');

                return;
            }
            $steps = WorkflowStep::query()->where('workflow_definition_id', $instance->workflow_definition_id)->where('sequence', $next)->get()
                ->filter(fn ($s) => $this->between($instance->amount, $s->min_amount, null) && $this->between($instance->days, $s->min_days, null));
            $instance->update(['current_sequence' => $next, 'status' => $steps->contains('is_final_processing', true) ? 'processing' : 'pending_approval']);
            $assigned = 0;
            foreach ($steps as $step) {
                $assignees = $this->approvers->resolve($step->approver_type, $step->approver_value, $instance, $step->alternate_user_id, $step->is_final_processing);
                // The same person does not approve twice in a row (manager who is also department head).
                if (! $step->is_final_processing && $assignees !== [] && $instance->tasks()->where('status', 'approved')->whereIn('assignee_id', $assignees)->exists()) {
                    continue;
                }
                if ($assignees === []) {
                    throw new BusinessRuleException("No eligible approver was found for \"$step->name\". Ask HR to check the reporting manager and approval workflow.", 'NO_APPROVER');
                }
                $assigned += $this->assign($instance, $step, $assignees);
            }
            if ($assigned > 0) {
                return;
            }
        }
    }

    private function assign(WorkflowInstance $instance, WorkflowStep $step, array $userIds, ?int $original = null, bool $escalated = false): int
    {
        $final = [];
        foreach ($userIds as $userId) {
            $actual = $this->approvers->delegateFor($userId, $instance->request_type);
            if (($actual === $instance->initiator_id && ! $step->is_final_processing) || $actual === $instance->employee?->user?->id) {
                $actual = $userId;
            }
            $final[$actual] = $original ?? ($actual === $userId ? null : $userId);
        }
        foreach ($final as $userId => $from) {
            WorkflowTask::query()->create(['workflow_instance_id' => $instance->id, 'workflow_step_id' => $step->id, 'sequence' => $step->sequence, 'assignee_id' => $userId,
                'original_assignee_id' => $from, 'due_at' => now()->addHours($step->deadline_hours), 'escalated_at' => $escalated ? now() : null]);
        }
        $this->outbox->notify('workflow.pending', array_keys($final), ['title' => $instance->title, 'employee' => $instance->employee?->full_name], '/approvals', $instance->subject_type, $instance->subject_id);
        $this->outbox->changed('approvals', $instance->subject_type, $instance->subject_id, $instance->employee_id, array_keys($final));

        return count($final);
    }

    private function close(WorkflowInstance $instance, Model $subject, string $status, ?string $comments = null): void
    {
        $instance->tasks()->where('status', 'pending')->update(['status' => 'cancelled', 'acted_at' => now()]);
        $instance->update(['status' => $status, 'completed_at' => now(), 'record_version' => $instance->record_version + 1]);
        $subject->forceFill(['status' => $status === 'completed' ? 'approved' : $status])->save();
        $effect = $this->effect($instance->request_type);
        $status === 'completed' ? $effect->approved($subject, $instance) : $effect->released($subject, $instance);
        if ($status !== 'cancelled') {
            $this->outbox->notify($status === 'completed' ? 'workflow.approved' : "workflow.$status", [$instance->initiator_id, $instance->employee?->user?->id],
                ['title' => $instance->title, 'comments' => $comments], $this->link($instance), $instance->subject_type, $instance->subject_id);
        }
        $this->outbox->changed($instance->request_type, $instance->subject_type, $instance->subject_id, $instance->employee_id, [$instance->initiator_id]);
    }

    private function log(WorkflowInstance $instance, ?int $taskId, ?int $userId, string $action, ?string $from, ?string $to, ?string $comments = null): void
    {
        WorkflowAction::query()->create(['workflow_instance_id' => $instance->id, 'workflow_task_id' => $taskId, 'user_id' => $userId, 'action' => $action, 'from_status' => $from, 'to_status' => $to, 'comments' => $comments]);
    }

    private function between(?string $value, ?string $min, ?string $max): bool
    {
        if ($min === null && $max === null) {
            return true;
        }

        return $value !== null && ($min === null || Dec::of($value)->isGreaterThanOrEqualTo($min)) && ($max === null || Dec::of($value)->isLessThanOrEqualTo($max));
    }
}
