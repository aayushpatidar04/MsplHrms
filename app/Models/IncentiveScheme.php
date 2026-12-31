<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IncentiveScheme extends BaseModel
{
    protected $table = 'incentive_schemes';

    protected $casts = [
        'effective_from' => 'date:Y-m-d',
        'effective_to' => 'date:Y-m-d',
        'min_target_percent' => 'decimal:2',
        'min_kpi_score' => 'decimal:2',
        'collection_required' => 'boolean',
        'collection_percent' => 'decimal:2',
        'fixed_amount' => 'decimal:2',
        'advance_percent' => 'decimal:2',
        'max_payout' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    public function incentiveSlabs(): HasMany
    {
        return $this->hasMany(IncentiveSlab::class, 'incentive_scheme_id');
    }

    public function incentiveTargets(): HasMany
    {
        return $this->hasMany(IncentiveTarget::class, 'incentive_scheme_id');
    }

    public function incentiveTransactions(): HasMany
    {
        return $this->hasMany(IncentiveTransaction::class, 'incentive_scheme_id');
    }

    public function incentivePayouts(): HasMany
    {
        return $this->hasMany(IncentivePayout::class, 'incentive_scheme_id');
    }
}
