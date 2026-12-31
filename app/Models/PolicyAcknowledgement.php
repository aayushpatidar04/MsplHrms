<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PolicyAcknowledgement extends BaseModel
{
    protected $table = 'policy_acknowledgements';

    protected $casts = [
        'acknowledged_at' => 'datetime',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class, 'policy_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
