<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiTemplateItem extends BaseModel
{
    protected $table = 'kpi_template_items';

    protected $casts = [
        'weightage' => 'decimal:2',
        'sequence' => 'integer',
    ];

    public function kpiTemplate(): BelongsTo
    {
        return $this->belongsTo(KpiTemplate::class, 'kpi_template_id');
    }

    public function kpiParameter(): BelongsTo
    {
        return $this->belongsTo(KpiParameter::class, 'kpi_parameter_id');
    }
}
