<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationRecord extends BaseModel
{
    protected $table = 'integration_records';

    protected $casts = [
        'payload' => 'array',
        'record_date' => 'date:Y-m-d',
        'processed_at' => 'datetime',
    ];

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class, 'integration_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
