<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncentivePayout extends BaseModel
{
    protected $table = 'incentive_payouts';

    protected $casts = [
        'eligible_value' => 'decimal:2',
        'target' => 'decimal:2',
        'achievement_percent' => 'decimal:2',
        'calculated_amount' => 'decimal:2',
        'advance_paid' => 'decimal:2',
        'recovered' => 'decimal:2',
        'payable_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'breakdown' => 'array',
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
