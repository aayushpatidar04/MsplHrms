<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends BaseModel
{
    protected $table = 'loans';

    protected $casts = [
        'amount' => 'decimal:2',
        'instalments' => 'integer',
        'interest_amount' => 'decimal:2',
        'total_repayable' => 'decimal:2',
        'outstanding' => 'decimal:2',
        'disbursed_on' => 'date:Y-m-d',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function loanType(): BelongsTo
    {
        return $this->belongsTo(LoanType::class, 'loan_type_id');
    }

    public function instalments(): HasMany
    {
        return $this->hasMany(LoanInstalment::class, 'loan_id');
    }
}
