<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Holiday extends BaseModel
{
    protected $table = 'holidays';

    protected $casts = [
        'holiday_date' => 'date:Y-m-d',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
