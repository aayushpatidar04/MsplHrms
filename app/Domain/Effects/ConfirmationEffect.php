<?php

namespace App\Domain\Effects;

use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Security\ReportingService;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use Illuminate\Database\Eloquent\Model;

class ConfirmationEffect extends SimpleEffect
{
    public function __construct(private LifecycleService $lifecycle, private ReportingService $reporting) {}

    public function submitting(Model $r): array
    {
        if ($r->action === 'extend' && (! $r->extend_to || $r->extend_to->lte($r->probation->end_date) || ! $r->reason)) {
            throw new BusinessRuleException('An extension needs a reason and a date after the current probation end date.', 'EXTENSION', 'extend_to');
        }

        return ['title' => ($r->action === 'confirm' ? 'Confirmation: ' : 'Probation extension: ').$r->employee->full_name];
    }

    public function approved(Model $r, WorkflowInstance $instance): void
    {
        $probation = $r->probation;
        if ($r->action === 'extend') {
            $probation->update(['status' => 'extended', 'original_end_date' => $probation->original_end_date ?? $probation->end_date, 'end_date' => $r->extend_to, 'extension_reason' => $r->reason]);

            return;
        }
        $today = Clock::today();
        $probation->update(['status' => 'confirmed', 'confirmed_on' => $today]);
        $r->employee->update(['confirmation_date' => $today]);
        $this->reporting->changeStatus($r->employee, 'confirmed', $today, 'Probation completed');
        if ($r->revised_annual_ctc) {
            $this->lifecycle->reviseSalary($r->employee, $r->revised_annual_ctc, $today, 'Confirmation');
        }
        $this->lifecycle->letter('CONFIRMATION', $r->employee);
    }
}
