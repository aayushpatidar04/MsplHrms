<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveLedgerEntry extends BaseModel
{
    use Concerns\LeaveLedgerEntryBehaviour;

    protected $table = 'leave_ledger_entries';

    protected $casts = [
        'year' => 'integer',
        'days' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'entry_date' => 'date:Y-m-d',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
