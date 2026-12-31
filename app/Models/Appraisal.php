<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appraisal extends BaseModel
{
    protected $table = 'appraisals';

    protected $casts = [
        'appraisal_date' => 'date:Y-m-d',
        'kpi_average_score' => 'decimal:2',
        'kpi_average_rating' => 'decimal:2',
        'competency_score' => 'decimal:2',
        'final_score' => 'decimal:2',
        'increment_percent' => 'decimal:2',
        'pip_required' => 'boolean',
        'next_appraisal_date' => 'date:Y-m-d',
        'acknowledged_at' => 'datetime',
    ];

    public function appraisalCycle(): BelongsTo
    {
        return $this->belongsTo(AppraisalCycle::class, 'appraisal_cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function recommendedDesignation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'recommended_designation_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(AppraisalScore::class, 'appraisal_id');
    }
}
