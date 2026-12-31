<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportRun extends BaseModel
{
    protected $table = 'report_runs';

    protected $casts = [
        'filters' => 'array',
        'rows' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
