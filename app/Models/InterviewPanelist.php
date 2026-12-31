<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewPanelist extends BaseModel
{
    protected $table = 'interview_panelists';

    protected $casts = [
        'technical_score' => 'decimal:2',
        'communication_score' => 'decimal:2',
        'culture_score' => 'decimal:2',
        'submitted_at' => 'datetime',
    ];

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class, 'interview_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
