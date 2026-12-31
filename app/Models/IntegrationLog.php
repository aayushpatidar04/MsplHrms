<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationLog extends BaseModel
{
    protected $table = 'integration_logs';

    protected $casts = [
        'records' => 'integer',
        'duration_ms' => 'integer',
    ];

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class, 'integration_id');
    }
}
