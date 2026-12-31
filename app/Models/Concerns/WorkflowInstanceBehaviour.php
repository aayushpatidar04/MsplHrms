<?php

namespace App\Models\Concerns;

use App\Models\WorkflowTask;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

trait WorkflowInstanceBehaviour
{
    public const OPEN = ['pending_approval', 'escalated', 'processing'];

    /** subject_type stores the table name; the morph map in AppServiceProvider resolves it. */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(WorkflowTask::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
