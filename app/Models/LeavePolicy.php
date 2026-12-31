<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeavePolicy extends BaseModel
{
    protected $table = 'leave_policies';

    protected $casts = [
        'annual_quota' => 'decimal:2',
        'max_carry_forward' => 'decimal:2',
        'max_consecutive_days' => 'decimal:2',
        'encashable' => 'boolean',
        'allow_negative' => 'boolean',
        'min_service_days' => 'integer',
        'expires_after_days' => 'integer',
        'effective_from' => 'date:Y-m-d',
        'effective_to' => 'date:Y-m-d',
    ];

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'grade_id');
    }
}
