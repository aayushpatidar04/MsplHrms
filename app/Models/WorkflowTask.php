<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowTask extends BaseModel
{
    protected $table = 'workflow_tasks';

    protected $casts = [
        'sequence' => 'integer',
        'due_at' => 'datetime',
        'reminded_at' => 'datetime',
        'escalated_at' => 'datetime',
        'acted_at' => 'datetime',
    ];

    public function workflowInstance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class, 'workflow_instance_id');
    }

    public function workflowStep(): BelongsTo
    {
        return $this->belongsTo(WorkflowStep::class, 'workflow_step_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function originalAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'original_assignee_id');
    }

    public function workflowActions(): HasMany
    {
        return $this->hasMany(WorkflowAction::class, 'workflow_task_id');
    }
}
