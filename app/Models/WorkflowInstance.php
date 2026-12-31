<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowInstance extends BaseModel
{
    use Concerns\WorkflowInstanceBehaviour;

    protected $table = 'workflow_instances';

    protected $casts = [
        'subject_id' => 'integer',
        'amount' => 'decimal:2',
        'days' => 'decimal:4',
        'current_sequence' => 'integer',
        'record_version' => 'integer',
        'submitted_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function workflowDefinition(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiator_id');
    }

    public function workflowTasks(): HasMany
    {
        return $this->hasMany(WorkflowTask::class, 'workflow_instance_id');
    }

    public function workflowActions(): HasMany
    {
        return $this->hasMany(WorkflowAction::class, 'workflow_instance_id');
    }
}
