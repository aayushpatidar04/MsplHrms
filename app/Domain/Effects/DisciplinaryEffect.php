<?php

namespace App\Domain\Effects;

use App\Domain\Lifecycle\LetterService;
use App\Domain\Security\ReportingService;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;

/** The system never decides: an action is only recorded after people have approved it. */
class DisciplinaryEffect extends SimpleEffect
{
    public function __construct(private LetterService $letters, private ReportingService $reporting) {}

    public function submitting(Model $c): array
    {
        if (! $c->proposed_action || ! $c->decision) {
            throw new BusinessRuleException('Record the proposed action and the reasoning before sending for approval.', 'CASE_INCOMPLETE', 'decision');
        }

        // No details here: approval lists and notifications are widely visible.
        return ['title' => "Confidential case $c->case_number"];
    }

    public function approved(Model $c, WorkflowInstance $instance): void
    {
        $c->forceFill(['stage' => 'closed', 'closed_at' => now()])->save();
        if (in_array($c->proposed_action, ['warning', 'final_warning'], true)) {
            $this->letters->issue('WARNING', $c->employee, ['details' => $c->category]);
        } elseif ($c->proposed_action === 'suspension') {
            $this->reporting->changeStatus($c->employee, 'suspended', remarks: "Case $c->case_number");
        } elseif ($c->proposed_action === 'termination') {
            $c->employee->update(['last_working_day' => $c->employee->last_working_day ?? now()->toDateString()]);
            $this->reporting->changeStatus($c->employee, 'terminated', remarks: "Case $c->case_number");
        }
    }
}
