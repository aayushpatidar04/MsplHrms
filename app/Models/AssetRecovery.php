<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetRecovery extends BaseModel
{
    protected $table = 'asset_recoveries';

    protected $casts = [
        'total_amount' => 'decimal:2',
        'instalment_amount' => 'decimal:2',
        'recovered_amount' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
