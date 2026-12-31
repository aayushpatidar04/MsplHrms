<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SettlementLine extends BaseModel
{
    protected $table = 'settlement_lines';

    protected $casts = [
        'amount' => 'decimal:2',
        'basis' => 'array',
    ];

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class, 'settlement_id');
    }
}
