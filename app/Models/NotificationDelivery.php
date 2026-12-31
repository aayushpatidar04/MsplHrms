<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDelivery extends BaseModel
{
    protected $table = 'notification_deliveries';

    protected $casts = [
        'attempts' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function hrmsNotification(): BelongsTo
    {
        return $this->belongsTo(HrmsNotification::class, 'hrms_notification_id');
    }

    public function deviceToken(): BelongsTo
    {
        return $this->belongsTo(DeviceToken::class, 'device_token_id');
    }
}
