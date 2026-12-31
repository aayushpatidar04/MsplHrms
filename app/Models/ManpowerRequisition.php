<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManpowerRequisition extends BaseModel
{
    protected $table = 'manpower_requisitions';

    protected $casts = [
        'positions' => 'integer',
        'budget_annual_ctc' => 'decimal:2',
        'required_by' => 'date:Y-m-d',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requested_by_id');
    }

    public function replacementFor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'replacement_for_id');
    }

    public function vacancies(): HasMany
    {
        return $this->hasMany(Vacancy::class, 'manpower_requisition_id');
    }
}
