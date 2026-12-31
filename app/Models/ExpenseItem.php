<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseItem extends BaseModel
{
    protected $table = 'expense_items';

    protected $casts = [
        'expense_date' => 'date:Y-m-d',
        'kilometres' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function expenseClaim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }
}
