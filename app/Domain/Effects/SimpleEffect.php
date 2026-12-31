<?php

namespace App\Domain\Effects;

use App\Contracts\WorkflowEffect;
use App\Models\WorkflowInstance;
use Illuminate\Database\Eloquent\Model;

/** Requests whose approval only needs recording. */
class SimpleEffect implements WorkflowEffect
{
    public function submitting(Model $subject): array
    {
        $label = config('hrms_workflow_labels.'.$subject->getTable());

        return ['title' => collect([$label, $subject->getAttribute('title') ?? $subject->getAttribute('employee')?->full_name])->filter()->implode(': ') ?: null];
    }

    public function approved(Model $subject, WorkflowInstance $instance): void {}

    public function released(Model $subject, WorkflowInstance $instance): void {}
}
