<?php

namespace App\Models;

class NotificationTemplate extends BaseModel
{
    protected $table = 'notification_templates';

    protected $casts = [
        'is_active' => 'boolean',
        'conditions' => 'array',
    ];
}
