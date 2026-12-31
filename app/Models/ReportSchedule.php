<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportSchedule extends BaseModel
{
    protected $table = 'report_schedules';

    protected $casts = [
        'filters' => 'array',
        'recipients' => 'array',
        'last_run_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
