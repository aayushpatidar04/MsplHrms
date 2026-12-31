<?php

namespace App\Domain\Resources;

use App\Domain\Attendance\AttendanceService;
use App\Domain\Effects\AmountEffect;
use App\Domain\Incentives\IncentiveService;
use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Notifications\Outbox;
use App\Domain\Payroll\PayrollService;
use App\Models\AssetAssignment;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStep;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Buttons on a record that do more than edit a column. Declared in config/hrms.php record_actions. */
class RecordActions
{
    public function __construct(private Access $access, private Outbox $outbox, private LifecycleService $lifecycle, private DomainHooks $hooks) {}

    /** @return list<array{name: string, label: string, fields: array}> */
    public function available(User $user, string $key, Model $record): array
    {
        $out = [];
        foreach (config('hrms.record_actions') as $name => [$label, $permission, $statuses, $fields]) {
            [$table, $action] = explode('.', $name);
            $status = $record->status ?? $record->verification_status;
            if ($table !== $key || ($statuses !== null && ! in_array($status, $statuses, true)) || $this->done($key, $action, $record)) {
                continue;
            }
            if ($permission === 'self' ? $this->access->isOwn($user, $key, $record) : $user->allows($permission)) {
                $out[] = ['name' => $action, 'label' => $label, 'fields' => $fields];
            }
        }

        return $out;
    }

    /** @return string|null extra message, shown once */
    public function run(User $user, string $key, Model $record, string $action, array $input): ?string
    {
        if (! collect($this->available($user, $key, $record))->contains('name', $action)) {
            abort(403, 'This action is not available.');
        }

        return DB::transaction(function () use ($user, $key, $record, $action, $input) {
            $r = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $amount = fn () => preg_match('/^\d+(\.\d{1,2})?$/', (string) ($input['amount'] ?? '')) ? (string) $input['amount'] : throw new BusinessRuleException('Enter a valid amount.', 'AMOUNT', 'amount');

            return match ("$key.$action") {
                'employees.create_login' => $this->createLogin($r, $input),
                'loans.disburse' => tap(null, fn () => AmountEffect::schedule($r)),
                'loans.prepay' => tap(null, fn () => $this->prepay($r, $amount())),
                'expense_claims.pay' => tap(null, function () use ($r, $input) {
                    $r->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_reference' => $input['payment_reference'] ?? null]);
                    $this->outbox->notify('expense.paid', [$r->employee->user?->id], ['title' => $r->title], "/r/expense_claims/$r->id", 'expense_claims', $r->id);
                }),
                'expense_advances.pay' => tap(null, fn () => $r->update(['paid_at' => now()])),
                'assets.assign' => tap(null, function () use ($r, $input) {
                    $employeeId = $input['employee_id'] ?? throw new BusinessRuleException('Choose an employee.', 'EMPLOYEE', 'employee_id');
                    $a = AssetAssignment::query()->create(['asset_id' => $r->id, 'employee_id' => $employeeId, 'assigned_on' => Clock::today(), 'due_back_on' => $input['due_back_on'] ?? null, 'issue_condition' => $r->condition, 'remarks' => $input['remarks'] ?? null]);
                    $r->update(['status' => 'assigned']);
                    $this->outbox->notify('asset.assigned', [$a->employee->user?->id], ['asset' => $r->name], "/r/asset_assignments/$a->id", 'asset_assignments', $a->id);
                }),
                'asset_assignments.return' => tap(null, function () use ($r, $input) {
                    $r->update(['returned_on' => Clock::today(), 'return_condition' => $input['return_condition'] ?? null]);
                    $r->asset->update(['status' => 'available', 'condition' => in_array($input['return_condition'] ?? '', ['new', 'good', 'fair', 'damaged', 'scrapped'], true) ? $input['return_condition'] : $r->asset->condition]);
                }),
                'asset_assignments.acknowledge', 'letters.acknowledge', 'appraisals.acknowledge' => tap(null, fn () => $r->update(['acknowledged_at' => now()])),
                'policies.publish' => tap(null, function () use ($r) {
                    $r->newQuery()->where('code', $r->code)->where('status', 'published')->update(['status' => 'archived']);
                    $r->update(['status' => 'published', 'published_at' => now()]);
                    $this->outbox->notify('policy.published', $this->hooks->audience($r), ['title' => $r->title], "/policies/$r->id", 'policies', $r->id);
                }),
                'policies.new_version' => 'Version '.$r->newQuery()->create(['version' => $r->newQuery()->where('code', $r->code)->max('version') + 1, 'status' => 'draft', 'previous_id' => $r->id, 'effective_from' => Clock::today()] + $r->only(['code', 'title', 'category', 'content', 'branch_ids', 'department_ids', 'is_mandatory']))->version.' created as a draft.',
                'tickets.assign' => tap(null, function () use ($r, $input) {
                    $r->update(['assignee_id' => $input['assignee_id'] ?? null, 'status' => 'in_progress']);
                    $this->outbox->notify('ticket.assigned', [$r->assignee?->user?->id], ['number' => $r->ticket_number, 'subject' => $r->is_confidential ? 'Confidential request' : $r->subject], "/r/tickets/$r->id", 'tickets', $r->id);
                }),
                'tickets.resolve' => tap(null, function () use ($r, $input) {
                    $r->update(['resolution' => ($input['resolution'] ?? null) ?: throw new BusinessRuleException('Describe the resolution.', 'RESOLUTION', 'resolution'), 'status' => 'resolved', 'resolved_at' => now()]);
                    $this->outbox->notify('ticket.resolved', [$r->employee->user?->id], ['number' => $r->ticket_number], "/r/tickets/$r->id", 'tickets', $r->id);
                }),
                'tickets.close' => tap(null, fn () => $r->update(['status' => 'closed', 'closed_at' => now(), 'rating' => max(1, min(5, (int) ($input['rating'] ?? 5)))])),
                'tickets.reopen' => tap(null, fn () => $r->update(['status' => 'reopened', 'resolved_at' => null, 'closed_at' => null])),
                'tasks.verify' => tap(null, fn () => $r->owner_id === $user->employee_id ? throw new BusinessRuleException('Someone else must verify your task.', 'SELF_APPROVAL') : $r->update(['status' => 'verified', 'verified_by' => $user->id])),
                'tasks.reopen' => tap(null, fn () => $r->update(['status' => 'reopened', 'completed_at' => null, 'verified_by' => null, 'progress' => min($r->progress, 90), 'delay_reason' => $input['delay_reason'] ?? $r->delay_reason])),
                'probations.schedule' => tap(null, fn () => $this->lifecycle->scheduleReviews($r)),
                'employee_documents.verify', 'statutory_rules.verify' => tap(null, fn () => $r->update(['verified_at' => now(), 'verified_by' => $user->id])),
                'job_offers.accept' => 'Employee '.$this->lifecycle->hire($r)->label().' created in pre-joining status.',
                'attendance_punches.accept' => tap(null, fn () => app(AttendanceService::class)->verify($r, true, $user->id)),
                'attendance_punches.refuse' => tap(null, fn () => app(AttendanceService::class)->verify($r, false, $user->id, $input['remarks'] ?? null)),
                'resignations.settle' => 'Settlement prepared: net ₹'.$this->lifecycle->prepareSettlement($r)->net_payable,
                'settlements.pay' => tap(null, fn () => $this->lifecycle->completeExit($r)),
                'incentive_payouts.recover' => tap(null, fn () => app(IncentiveService::class)->recover($r, $amount())),
                'compliance_filings.file' => tap(null, fn () => $r->update(['status' => 'filed', 'filed_on' => Clock::today(), 'challan_number' => $input['challan_number'] ?? null, 'amount' => ($input['amount'] ?? null) ?: null])),
                'biometric_devices.rotate_key' => $this->deviceKey($r),
                'workflow_definitions.new_version' => $this->newWorkflowVersion($r),
            };
        });
    }

    private function done(string $key, string $action, Model $r): bool
    {
        return match ("$key.$action") {
            'employees.create_login' => $r->user()->exists(),
            'asset_assignments.return' => $r->returned_on !== null,
            'asset_assignments.acknowledge', 'letters.acknowledge', 'appraisals.acknowledge' => $r->acknowledged_at !== null,
            'employee_documents.verify', 'statutory_rules.verify' => $r->verified_at !== null,
            'expense_claims.pay' => $r->payment_status === 'paid',
            'expense_advances.pay', 'settlements.pay' => $r->paid_at !== null,
            'job_offers.accept' => $r->accepted_at !== null,
            default => false,
        };
    }

    private function createLogin(Model $employee, array $input): string
    {
        $email = Str::lower(trim((string) ($input['email'] ?? $employee->work_email)));
        $role = $input['role'] ?? 'executive';
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::query()->where('email', $email)->exists()) {
            throw new BusinessRuleException('Enter an e-mail address that is not already used.', 'EMAIL', 'email');
        }
        // Handing out a privileged role is a separate right from creating logins.
        if (in_array($role, config('hrms.privileged_roles'), true) && ! auth()->user()->hasRole('system_admin')) {
            throw new BusinessRuleException('Only a System Administrator can create privileged logins.', 'PRIVILEGED_ROLE', 'role');
        }
        $user = User::query()->create(['name' => $employee->full_name, 'email' => $email, 'phone' => $employee->phone, 'employee_id' => $employee->id, 'password' => Str::random(48), 'must_change_password' => false]);
        $user->assignRole($role);
        DB::afterCommit(fn () => Password::sendResetLink(['email' => $email]));

        return "Login created. A link to set the password was sent to $email.";
    }

    private function prepay(Model $loan, string $amount): void
    {
        if (Dec::of($amount)->isGreaterThan($loan->outstanding)) {
            throw new BusinessRuleException("Only ₹$loan->outstanding is outstanding.", 'PREPAY', 'amount');
        }
        $left = Dec::of($amount);
        // Newest instalments go first, so the monthly deduction stays the same and the loan ends sooner.
        foreach ($loan->instalments()->where('status', 'due')->orderByDesc('number')->get() as $i) {
            if (! $left->isPositive()) {
                break;
            }
            $use = Dec::min(Dec::of($i->amount)->minus($i->paid_amount), $left);
            app(PayrollService::class)->payInstalment($i, Dec::round($use), null);
            $left = $left->minus($use);
        }
    }

    private function deviceKey(Model $device): string
    {
        $key = Str::random(48);
        $device->update(['api_key_hash' => hash('sha256', $key)]);

        return "Device key (shown once): $key";
    }

    private function newWorkflowVersion(WorkflowDefinition $old): string
    {
        $new = WorkflowDefinition::query()->create(['version' => WorkflowDefinition::query()->where('request_type', $old->request_type)->max('version') + 1] + $old->only(['request_type', 'name', 'company_id', 'branch_id', 'department_id', 'designation_id', 'grade_id', 'hierarchy_level', 'min_amount', 'max_amount', 'min_days', 'max_days', 'priority']));
        foreach (WorkflowStep::query()->where('workflow_definition_id', $old->id)->get() as $step) {
            WorkflowStep::query()->create(['workflow_definition_id' => $new->id] + $step->only(['sequence', 'name', 'approver_type', 'approver_value', 'min_amount', 'min_days', 'require_all', 'is_final_processing', 'deadline_hours', 'escalate_to_type', 'escalate_to_value', 'alternate_user_id']));
        }
        $old->update(['is_active' => false]);

        return "Version $new->version is now active; requests already in progress stay on version $old->version.";
    }
}
