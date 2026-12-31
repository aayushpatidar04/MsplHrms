<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitKpi extends BaseModel
{
    protected $table = 'unit_kpis';

    protected $casts = [
        'unit_id' => 'integer',
        'target' => 'decimal:4',
        'achieved' => 'decimal:4',
        'weightage' => 'decimal:2',
    ];

    public function kpiParameter(): BelongsTo
    {
        return $this->belongsTo(KpiParameter::class, 'kpi_parameter_id');
    }
}
