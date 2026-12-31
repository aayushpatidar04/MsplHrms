<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisciplinaryCase extends BaseModel
{
    protected $table = 'disciplinary_cases';

    protected $casts = [
        'incident_date' => 'date:Y-m-d',
        'review_date' => 'date:Y-m-d',
        'closed_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reported_by_id');
    }

    public function investigator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'investigator_id');
    }

    public function disciplinaryEvents(): HasMany
    {
        return $this->hasMany(DisciplinaryEvent::class, 'disciplinary_case_id');
    }
}
