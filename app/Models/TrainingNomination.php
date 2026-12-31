<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingNomination extends BaseModel
{
    protected $table = 'training_nominations';

    protected $casts = [
        'attended' => 'boolean',
        'assessment_score' => 'decimal:2',
        'effectiveness_score' => 'decimal:2',
    ];

    public function trainingSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
