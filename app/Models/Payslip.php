<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payslip extends BaseModel
{
    use Concerns\PayslipBehaviour;

    protected $table = 'payslips';

    protected $casts = [
        'days_in_month' => 'decimal:2',
        'payable_days' => 'decimal:2',
        'lop_days' => 'decimal:2',
        'gross_earnings' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_pay' => 'decimal:2',
        'employer_cost' => 'decimal:2',
        'ctc_month' => 'decimal:2',
        'snapshot' => 'array',
        'published_at' => 'datetime',
    ];

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class, 'payslip_id');
    }

    public function instalments(): HasMany
    {
        return $this->hasMany(LoanInstalment::class, 'payslip_id');
    }
}
