<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiRatingBand extends BaseModel
{
    protected $table = 'kpi_rating_bands';

    protected $casts = [
        'min_score' => 'decimal:2',
        'max_score' => 'decimal:2',
        'rating' => 'decimal:2',
        'payout_percent' => 'decimal:2',
    ];

    public function kpiRatingScheme(): BelongsTo
    {
        return $this->belongsTo(KpiRatingScheme::class, 'kpi_rating_scheme_id');
    }
}
