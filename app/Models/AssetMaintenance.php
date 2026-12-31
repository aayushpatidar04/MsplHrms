<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetMaintenance extends BaseModel
{
    protected $table = 'asset_maintenances';

    protected $casts = [
        'scheduled_on' => 'date:Y-m-d',
        'completed_on' => 'date:Y-m-d',
        'cost' => 'decimal:2',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
