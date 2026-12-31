<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class LoanType extends BaseModel
{
    protected $table = 'loan_types';

    protected $casts = [
        'is_salary_advance' => 'boolean',
        'max_amount' => 'decimal:2',
        'max_instalments' => 'integer',
        'interest_percent' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class, 'loan_type_id');
    }
}
