<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncentiveTransaction extends BaseModel
{
    protected $table = 'incentive_transactions';

    protected $casts = [
        'revenue' => 'decimal:2',
        'gross_margin' => 'decimal:2',
        'collected' => 'decimal:2',
        'transaction_date' => 'date:Y-m-d',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function incentiveScheme(): BelongsTo
    {
        return $this->belongsTo(IncentiveScheme::class, 'incentive_scheme_id');
    }
}
