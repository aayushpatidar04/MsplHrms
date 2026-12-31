<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiTemplate extends BaseModel
{
    protected $table = 'kpi_templates';

    protected $casts = [
        'is_active' => 'boolean',
        'legacy_id' => 'integer',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    public function kpiRatingScheme(): BelongsTo
    {
        return $this->belongsTo(KpiRatingScheme::class, 'kpi_rating_scheme_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KpiTemplateItem::class, 'kpi_template_id');
    }

    public function kpiSheets(): HasMany
    {
        return $this->hasMany(KpiSheet::class, 'kpi_template_id');
    }
}
