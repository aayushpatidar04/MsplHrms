<?php

namespace App\Http\Controllers;

use App\Domain\Workflow\WorkflowEngine;
use App\Models\User;
use App\Models\WorkflowTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public static function pending(User $user, ?string $type = null)
    {
        return WorkflowTask::query()->with(['workflowInstance.employee', 'workflowInstance.initiator', 'workflowStep'])->where('assignee_id', $user->id)->where('status', 'pending')
            ->when($type, fn ($q) => $q->whereHas('workflowInstance', fn ($i) => $i->where('request_type', $type)))->orderBy('due_at');
    }

    public static function present(WorkflowTask $t, WorkflowEngine $engine): array
    {
        $i = $t->workflowInstance;

        return ['id' => $t->id, 'title' => $i->title, 'type' => $i->request_type, 'type_label' => config("hrms.workflows.$i->request_type.1"), 'employee' => $i->employee?->full_name, 'raised_by' => $i->initiator->name, 'amount' => $i->amount, 'days' => $i->days, 'step' => $t->workflowStep->name,
            'processing' => $t->workflowStep->is_final_processing, 'submitted_at' => $i->submitted_at, 'due_at' => $t->due_at, 'overdue' => $t->due_at?->isPast() ?? false, 'delegated' => $t->original_assignee_id !== null, 'link' => $engine->link($i), 'record_type' => $i->subject_type, 'record_id' => $i->subject_id, 'version' => $i->record_version];
    }

    public function index(Request $request, WorkflowEngine $engine): Response
    {
        return Inertia::render('Approvals', [
            'tasks' => fn () => self::pending($request->user(), $request->query('type'))->paginate(25)->withQueryString()->through(fn ($t) => self::present($t, $engine)),
            'recent' => Inertia::defer(fn () => WorkflowTask::query()->with(['workflowInstance.employee', 'workflowInstance.initiator', 'workflowStep'])->where('assignee_id', $request->user()->id)->whereIn('status', ['approved', 'rejected', 'returned'])->latest('acted_at')->limit(15)->get()->map(fn ($t) => self::present($t, $engine) + ['decision' => $t->status, 'acted_at' => $t->acted_at])),
            'types' => collect(config('hrms.workflows'))->map(fn ($w, $k) => ['key' => $k, 'label' => $w[1]])->values(),
        ]);
    }

    public function act(Request $request, WorkflowEngine $engine, WorkflowTask $task, string $action): RedirectResponse
    {
        $data = $request->validate(['comments' => 'nullable|string|max:2000']);
        $engine->act($task, $request->user(), $action, $data['comments'] ?? null);

        return back()->with('success', ['approve' => 'Approved.', 'reject' => 'Rejected.', 'return' => 'Returned for correction.', 'clarify' => 'Clarification requested.'][$action]);
    }

    public function bulkApprove(Request $request, WorkflowEngine $engine): RedirectResponse
    {
        $ids = $request->validate(['ids' => 'required|array|max:50', 'ids.*' => 'integer'])['ids'];
        $tasks = WorkflowTask::query()->whereIn('id', $ids)->where('assignee_id', $request->user()->id)->get();
        $tasks->each(fn ($t) => $engine->act($t, $request->user(), 'approve'));

        return back()->with('success', $tasks->count().' approved.');
    }

    public function delegate(Request $request, WorkflowEngine $engine, WorkflowTask $task): RedirectResponse
    {
        abort_unless($task->assignee_id === $request->user()->id, 403);
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id', 'comments' => 'nullable|string|max:2000']);
        $engine->reassign($task, $data['user_id'], $request->user()->id, 'delegate', $data['comments'] ?? null);

        return back()->with('success', 'Passed on.');
    }
}
