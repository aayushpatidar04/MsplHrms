<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends BaseModel
{
    protected $table = 'announcements';

    protected $casts = [
        'branch_ids' => 'array',
        'department_ids' => 'array',
        'publish_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_pinned' => 'boolean',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
