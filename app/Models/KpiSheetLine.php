<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiSheetLine extends BaseModel
{
    protected $table = 'kpi_sheet_lines';

    protected $casts = [
        'weightage' => 'decimal:2',
        'achieved_value' => 'decimal:4',
        'achievement_percent' => 'decimal:2',
        'score' => 'decimal:2',
        'sequence' => 'integer',
        'legacy_id' => 'integer',
    ];

    public function kpiSheet(): BelongsTo
    {
        return $this->belongsTo(KpiSheet::class, 'kpi_sheet_id');
    }

    public function kpiParameter(): BelongsTo
    {
        return $this->belongsTo(KpiParameter::class, 'kpi_parameter_id');
    }

    public function kpiEntries(): HasMany
    {
        return $this->hasMany(KpiEntry::class, 'kpi_sheet_line_id');
    }
}
