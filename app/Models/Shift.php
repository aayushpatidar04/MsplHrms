<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends BaseModel
{
    protected $table = 'shifts';

    protected $casts = [
        'crosses_midnight' => 'boolean',
        'grace_in_minutes' => 'integer',
        'grace_out_minutes' => 'integer',
        'break_minutes' => 'integer',
        'full_day_minutes' => 'integer',
        'half_day_minutes' => 'integer',
        'overtime_after_minutes' => 'integer',
        'overtime_allowed' => 'boolean',
        'allowance' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function rosters(): HasMany
    {
        return $this->hasMany(ShiftRoster::class, 'shift_id');
    }

    public function attendanceDays(): HasMany
    {
        return $this->hasMany(AttendanceDay::class, 'shift_id');
    }
}
