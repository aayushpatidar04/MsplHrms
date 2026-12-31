<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Designation extends BaseModel
{
    protected $table = 'designations';

    protected $casts = [
        'hierarchy_level' => 'integer',
        'is_active' => 'boolean',
    ];

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'grade_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'designation_id');
    }

    public function employeeAssignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class, 'designation_id');
    }

    public function workflowDefinitions(): HasMany
    {
        return $this->hasMany(WorkflowDefinition::class, 'designation_id');
    }

    public function manpowerRequisitions(): HasMany
    {
        return $this->hasMany(ManpowerRequisition::class, 'designation_id');
    }

    public function jobDescriptions(): HasMany
    {
        return $this->hasMany(JobDescription::class, 'designation_id');
    }

    public function vacancies(): HasMany
    {
        return $this->hasMany(Vacancy::class, 'designation_id');
    }

    public function kpiTemplates(): HasMany
    {
        return $this->hasMany(KpiTemplate::class, 'designation_id');
    }

    public function incentiveSchemes(): HasMany
    {
        return $this->hasMany(IncentiveScheme::class, 'designation_id');
    }

    public function manpowerBudgets(): HasMany
    {
        return $this->hasMany(ManpowerBudget::class, 'designation_id');
    }
}
