<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiEntry extends BaseModel
{
    protected $table = 'kpi_entries';

    protected $casts = [
        'day' => 'integer',
        'entry_date' => 'date:Y-m-d',
        'proof' => 'array',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'note_seen_at' => 'datetime',
    ];

    public function kpiSheetLine(): BelongsTo
    {
        return $this->belongsTo(KpiSheetLine::class, 'kpi_sheet_line_id');
    }

    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
