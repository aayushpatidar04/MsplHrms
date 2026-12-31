<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppraisalCycle extends BaseModel
{
    protected $table = 'appraisal_cycles';

    protected $casts = [
        'kpi_weight' => 'decimal:2',
        'competency_weight' => 'decimal:2',
        'due_date' => 'date:Y-m-d',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function appraisals(): HasMany
    {
        return $this->hasMany(Appraisal::class, 'appraisal_cycle_id');
    }
}
