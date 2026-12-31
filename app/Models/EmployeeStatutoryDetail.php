<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeStatutoryDetail extends BaseModel
{
    protected $table = 'employee_statutory_details';

    protected $casts = [
        'pan' => 'encrypted',
        'uan' => 'encrypted',
        'pf_number' => 'encrypted',
        'esic_number' => 'encrypted',
        'pf_applicable' => 'boolean',
        'pf_on_full_wages' => 'boolean',
        'esic_applicable' => 'boolean',
        'pt_applicable' => 'boolean',
        'lwf_applicable' => 'boolean',
        'monthly_tds_override' => 'decimal:2',
    ];

    protected $hidden = ['pan', 'uan', 'pf_number', 'esic_number'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
