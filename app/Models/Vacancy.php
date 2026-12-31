<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vacancy extends BaseModel
{
    protected $table = 'vacancies';

    protected $casts = [
        'positions' => 'integer',
        'filled' => 'integer',
        'opened_on' => 'date:Y-m-d',
        'target_date' => 'date:Y-m-d',
        'closed_on' => 'date:Y-m-d',
        'recruitment_cost' => 'decimal:2',
    ];

    public function manpowerRequisition(): BelongsTo
    {
        return $this->belongsTo(ManpowerRequisition::class, 'manpower_requisition_id');
    }

    public function jobDescription(): BelongsTo
    {
        return $this->belongsTo(JobDescription::class, 'job_description_id');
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

    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'vacancy_id');
    }
}
