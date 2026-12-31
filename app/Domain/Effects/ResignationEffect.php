<?php

namespace App\Domain\Effects;

use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Security\ReportingService;
use App\Models\Resignation;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;

class ResignationEffect extends SimpleEffect
{
    public function __construct(private LifecycleService $lifecycle, private ReportingService $reporting) {}

    public function submitting(Model $r): array
    {
        if (Resignation::query()->where('employee_id', $r->employee_id)->whereKeyNot($r->id)->whereIn('status', ['pending_approval', 'approved'])->exists()) {
            throw new BusinessRuleException('A resignation is already in progress.', 'RESIGNATION_EXISTS');
        }
        $notice = $r->employee->grade?->notice_days ?? 30;
        $r->forceFill(['notice_days' => $notice, 'requested_last_day' => $r->requested_last_day ?? $r->submitted_on->addDays($notice)])->save();

        return ['title' => 'Resignation: '.$r->employee->full_name];
    }

    public function approved(Model $r, WorkflowInstance $instance): void
    {
        $last = $r->approved_last_day ?? $r->requested_last_day;
        $r->forceFill(['approved_last_day' => $last])->save();
        $r->employee->update(['last_working_day' => $last]);
        $this->reporting->changeStatus($r->employee, 'notice_period', $r->submitted_on->toDateString(), 'Resignation accepted');
        $this->lifecycle->startChecklist($r->employee, 'exit', $last->toDateString());
    }
}
