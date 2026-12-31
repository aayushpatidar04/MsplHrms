<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Integration extends BaseModel
{
    protected $table = 'integrations';

    protected $casts = [
        'credentials' => 'encrypted',
        'webhook_secret' => 'encrypted',
        'is_enabled' => 'boolean',
        'last_success_at' => 'datetime',
    ];

    protected $hidden = ['credentials', 'webhook_secret'];

    public function mappings(): HasMany
    {
        return $this->hasMany(IntegrationMapping::class, 'integration_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(IntegrationRecord::class, 'integration_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(IntegrationLog::class, 'integration_id');
    }
}
