<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Policy extends BaseModel
{
    protected $table = 'policies';

    protected $casts = [
        'version' => 'integer',
        'effective_from' => 'date:Y-m-d',
        'branch_ids' => 'array',
        'department_ids' => 'array',
        'is_mandatory' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function previous(): BelongsTo
    {
        return $this->belongsTo(Policy::class, 'previous_id');
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(PolicyAcknowledgement::class, 'policy_id');
    }
}
