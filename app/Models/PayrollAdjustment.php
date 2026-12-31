<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollAdjustment extends BaseModel
{
    protected $table = 'payroll_adjustments';

    protected $casts = [
        'amount' => 'decimal:2',
        'source_id' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function reversalOfPayslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class, 'reversal_of_payslip_id');
    }

    public function appliedPayslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class, 'applied_payslip_id');
    }
}
