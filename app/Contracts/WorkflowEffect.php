<?php

namespace App\Contracts;

use App\Models\WorkflowInstance;
use Illuminate\Database\Eloquent\Model;

/** What a module does when its request is submitted, approved or closed without approval. */
interface WorkflowEffect
{
    /** Validate and reserve (for example, hold leave balance). Return amount/days/title used by approval rules. */
    public function submitting(Model $subject): array;

    public function approved(Model $subject, WorkflowInstance $instance): void;

    /** Rejected, returned, withdrawn or cancelled. */
    public function released(Model $subject, WorkflowInstance $instance): void;
}
