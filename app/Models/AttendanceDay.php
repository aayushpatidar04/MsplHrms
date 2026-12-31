<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDay extends BaseModel
{
    protected $table = 'attendance_days';

    protected $casts = [
        'work_date' => 'date:Y-m-d',
        'first_in' => 'datetime',
        'last_out' => 'datetime',
        'worked_minutes' => 'integer',
        'break_minutes' => 'integer',
        'late_minutes' => 'integer',
        'early_minutes' => 'integer',
        'overtime_minutes' => 'integer',
        'payable_fraction' => 'decimal:2',
        'is_regularized' => 'boolean',
        'is_locked' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }
}
