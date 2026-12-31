<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfirmationRequest extends BaseModel
{
    protected $table = 'confirmation_requests';

    protected $casts = [
        'extend_to' => 'date:Y-m-d',
        'revised_annual_ctc' => 'decimal:2',
    ];

    public function probation(): BelongsTo
    {
        return $this->belongsTo(Probation::class, 'probation_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
