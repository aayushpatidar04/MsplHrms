<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiRatingScheme extends BaseModel
{
    protected $table = 'kpi_rating_schemes';

    protected $casts = [
        'zero_target_gives_zero' => 'boolean',
        'min_score_for_payout' => 'decimal:2',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function kpiRatingBands(): HasMany
    {
        return $this->hasMany(KpiRatingBand::class, 'kpi_rating_scheme_id');
    }

    public function kpiTemplates(): HasMany
    {
        return $this->hasMany(KpiTemplate::class, 'kpi_rating_scheme_id');
    }
}
