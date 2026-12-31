<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BiometricDevice extends BaseModel
{
    protected $table = 'biometric_devices';

    protected $casts = [
        'last_sync_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function biometricEmployeeMaps(): HasMany
    {
        return $this->hasMany(BiometricEmployeeMap::class, 'biometric_device_id');
    }
}
