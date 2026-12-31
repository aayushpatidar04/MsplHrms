<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiParameter extends BaseModel
{
    protected $table = 'kpi_parameters';

    protected $casts = [
        'is_active' => 'boolean',
        'legacy_id' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(KpiTemplateItem::class, 'kpi_parameter_id');
    }

    public function kpiSheetLines(): HasMany
    {
        return $this->hasMany(KpiSheetLine::class, 'kpi_parameter_id');
    }

    public function unitKpis(): HasMany
    {
        return $this->hasMany(UnitKpi::class, 'kpi_parameter_id');
    }
}
