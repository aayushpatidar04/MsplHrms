<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Resignation extends BaseModel
{
    protected $table = 'resignations';

    protected $casts = [
        'submitted_on' => 'date:Y-m-d',
        'notice_days' => 'integer',
        'requested_last_day' => 'date:Y-m-d',
        'approved_last_day' => 'date:Y-m-d',
        'exited_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function exitInterviews(): HasMany
    {
        return $this->hasMany(ExitInterview::class, 'resignation_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class, 'resignation_id');
    }
}
