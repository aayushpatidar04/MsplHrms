<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends BaseModel
{
    protected $table = 'expense_categories';

    protected $casts = [
        'is_per_km' => 'boolean',
        'rate_per_km' => 'decimal:2',
        'requires_receipt' => 'boolean',
        'receipt_above' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function expenseLimits(): HasMany
    {
        return $this->hasMany(ExpenseLimit::class, 'expense_category_id');
    }

    public function expenseItems(): HasMany
    {
        return $this->hasMany(ExpenseItem::class, 'expense_category_id');
    }
}
