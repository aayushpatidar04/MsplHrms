<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends BaseModel
{
    protected $table = 'notification_preferences';

    protected $casts = [
        'in_app' => 'boolean',
        'push' => 'boolean',
        'email' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
