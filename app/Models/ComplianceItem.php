<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComplianceItem extends BaseModel
{
    protected $table = 'compliance_items';

    protected $casts = [
        'due_day' => 'integer',
        'due_month_offset' => 'integer',
        'remind_days_before' => 'integer',
        'is_active' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function complianceFilings(): HasMany
    {
        return $this->hasMany(ComplianceFiling::class, 'compliance_item_id');
    }
}
