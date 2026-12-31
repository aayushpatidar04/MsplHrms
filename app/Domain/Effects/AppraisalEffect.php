<?php

namespace App\Domain\Effects;

use App\Domain\Lifecycle\LetterService;
use App\Domain\Lifecycle\LifecycleService;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Dec;
use Illuminate\Database\Eloquent\Model;

class AppraisalEffect extends SimpleEffect
{
    public function __construct(private LifecycleService $lifecycle, private LetterService $letters) {}

    public function submitting(Model $a): array
    {
        if (! $a->manager_comments) {
            throw new BusinessRuleException('The manager assessment must be completed first.', 'APPRAISAL_STAGE', 'manager_comments');
        }
        $this->lifecycle->scoreAppraisal($a);
        $a->forceFill(['stage' => 'management'])->save();

        return ['title' => 'Appraisal: '.$a->employee->full_name." (score $a->final_score)", 'amount' => null];
    }

    public function approved(Model $a, WorkflowInstance $instance): void
    {
        $a->forceFill(['stage' => 'completed'])->save();
        $from = ($a->appraisal_date ?? now())->toDateString();
        if ($a->increment_percent && Dec::of($a->increment_percent)->isPositive() && $salary = $this->lifecycle->currentSalary($a->employee, $from)) {
            $this->lifecycle->reviseSalary($a->employee, Dec::round(Dec::of($salary->annual_ctc)->plus(Dec::percent($salary->annual_ctc, $a->increment_percent))), $from, 'Annual appraisal');
        }
        $this->letters->issue($a->recommended_designation_id ? 'PROMOTION' : 'INCREMENT', $a->employee);
    }

    public function released(Model $a, WorkflowInstance $instance): void
    {
        $a->forceFill(['stage' => 'manager'])->save();
    }
}
