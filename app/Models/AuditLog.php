<?php

namespace App\Models;

class AuditLog extends BaseModel
{
    use Concerns\AuditLogBehaviour;

    protected $table = 'audit_logs';

    protected $casts = [
        'user_id' => 'integer',
        'record_id' => 'integer',
        'old_values' => 'array',
        'new_values' => 'array',
    ];
}
