<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeBankAccount extends BaseModel
{
    protected $table = 'employee_bank_accounts';

    protected $casts = [
        'account_number' => 'encrypted',
        'ifsc' => 'encrypted',
        'is_primary' => 'boolean',
        'verified_at' => 'datetime',
    ];

    protected $hidden = ['account_number', 'ifsc'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function verifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
