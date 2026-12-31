<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowStep extends BaseModel
{
    protected $table = 'workflow_steps';

    protected $casts = [
        'sequence' => 'integer',
        'min_amount' => 'decimal:2',
        'min_days' => 'decimal:4',
        'require_all' => 'boolean',
        'is_final_processing' => 'boolean',
        'deadline_hours' => 'integer',
    ];

    public function workflowDefinition(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id');
    }

    public function alternateUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'alternate_user_id');
    }

    public function workflowTasks(): HasMany
    {
        return $this->hasMany(WorkflowTask::class, 'workflow_step_id');
    }
}
