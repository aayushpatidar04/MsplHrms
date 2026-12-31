<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayslipLine extends BaseModel
{
    protected $table = 'payslip_lines';

    protected $casts = [
        'amount' => 'decimal:2',
        'basis' => 'array',
        'sequence' => 'integer',
    ];

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class, 'payslip_id');
    }
}
