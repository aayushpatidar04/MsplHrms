<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends BaseModel
{
    protected $table = 'leave_types';

    protected $casts = [
        'is_paid' => 'boolean',
        'allow_half_day' => 'boolean',
        'requires_document_after_days' => 'integer',
        'is_active' => 'boolean',
    ];

    public function leavePolicies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class, 'leave_type_id');
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class, 'leave_type_id');
    }

    public function leaveLedgerEntries(): HasMany
    {
        return $this->hasMany(LeaveLedgerEntry::class, 'leave_type_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'leave_type_id');
    }
}
