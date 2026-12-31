<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Interview extends BaseModel
{
    protected $table = 'interviews';

    protected $casts = [
        'scheduled_at' => 'datetime',
    ];

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function panelists(): HasMany
    {
        return $this->hasMany(InterviewPanelist::class, 'interview_id');
    }
}
