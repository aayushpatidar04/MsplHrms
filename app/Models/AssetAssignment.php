<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAssignment extends BaseModel
{
    protected $table = 'asset_assignments';

    protected $casts = [
        'assigned_on' => 'date:Y-m-d',
        'due_back_on' => 'date:Y-m-d',
        'returned_on' => 'date:Y-m-d',
        'acknowledged_at' => 'datetime',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
