<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseClaim extends BaseModel
{
    protected $table = 'expense_claims';

    protected $casts = [
        'claim_date' => 'date:Y-m-d',
        'total_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'advance_adjusted' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function travelRequest(): BelongsTo
    {
        return $this->belongsTo(TravelRequest::class, 'travel_request_id');
    }

    public function expenseItems(): HasMany
    {
        return $this->hasMany(ExpenseItem::class, 'expense_claim_id');
    }
}
