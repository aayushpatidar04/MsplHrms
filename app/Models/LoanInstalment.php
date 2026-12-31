<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanInstalment extends BaseModel
{
    protected $table = 'loan_instalments';

    protected $casts = [
        'number' => 'integer',
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'paid_on' => 'date:Y-m-d',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class, 'loan_id');
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class, 'payslip_id');
    }
}
