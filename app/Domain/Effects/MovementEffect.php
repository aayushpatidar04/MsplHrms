<?php

namespace App\Domain\Effects;

use App\Domain\Lifecycle\LifecycleService;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use Illuminate\Database\Eloquent\Model;

class MovementEffect extends SimpleEffect
{
    public function __construct(private LifecycleService $lifecycle) {}

    public function submitting(Model $m): array
    {
        if (! collect($m->only(['to_branch_id', 'to_department_id', 'to_designation_id', 'to_grade_id', 'to_manager_id', 'new_annual_ctc']))->filter()->count()) {
            throw new BusinessRuleException('Choose at least one thing that changes: branch, department, designation, grade, manager or salary.', 'MOVEMENT_EMPTY', 'type');
        }

        return ['title' => ucwords(str_replace('_', ' ', $m->type)).': '.$m->employee->full_name.' from '.$m->effective_date->format('d/m/Y'), 'amount' => $m->new_annual_ctc];
    }

    public function approved(Model $m, WorkflowInstance $instance): void
    {
        // Future-dated movements are applied by the daily scheduler on the effective date.
        if ($m->effective_date->toDateString() <= Clock::today()) {
            $this->lifecycle->applyMovement($m);
        }
    }
}
