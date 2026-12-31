<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePunch extends BaseModel
{
    use Concerns\AttendancePunchBehaviour;

    protected $table = 'attendance_punches';

    protected $casts = [
        'punched_at' => 'datetime',
        'server_received_at' => 'datetime',
        'device_time' => 'datetime',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'accuracy_m' => 'decimal:4',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function verifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
