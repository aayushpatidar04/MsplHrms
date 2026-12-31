<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatutoryRule extends BaseModel
{
    protected $table = 'statutory_rules';

    protected $casts = [
        'effective_from' => 'date:Y-m-d',
        'effective_to' => 'date:Y-m-d',
        'config' => 'array',
        'verified_at' => 'datetime',
    ];

    public function verifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
