<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncentiveSlab extends BaseModel
{
    protected $table = 'incentive_slabs';

    protected $casts = [
        'min_value' => 'decimal:2',
        'max_value' => 'decimal:2',
        'rate_percent' => 'decimal:2',
        'fixed_amount' => 'decimal:2',
    ];

    public function incentiveScheme(): BelongsTo
    {
        return $this->belongsTo(IncentiveScheme::class, 'incentive_scheme_id');
    }
}
