<?php

namespace App\Models;

class OutboxEvent extends BaseModel
{
    protected $table = 'outbox_events';

    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'datetime',
        'processed_at' => 'datetime',
        'attempts' => 'integer',
    ];
}
