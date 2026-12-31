<?php

namespace App\Models;

class IdempotencyKey extends BaseModel
{
    protected $table = 'idempotency_keys';

    protected $casts = [
        'user_id' => 'integer',
        'status_code' => 'integer',
    ];
}
