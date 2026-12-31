<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Grade extends BaseModel
{
    protected $table = 'grades';

    protected $casts = [
        'rank' => 'integer',
        'notice_days' => 'integer',
        'probation_months' => 'integer',
        'is_active' => 'boolean',
    ];

    public function designations(): HasMany
    {
        return $this->hasMany(Designation::class, 'grade_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'grade_id');
    }

    public function employeeAssignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class, 'grade_id');
    }

    public function workflowDefinitions(): HasMany
    {
        return $this->hasMany(WorkflowDefinition::class, 'grade_id');
    }

    public function leavePolicies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class, 'grade_id');
    }

    public function salaryStructures(): HasMany
    {
        return $this->hasMany(SalaryStructure::class, 'grade_id');
    }

    public function expenseLimits(): HasMany
    {
        return $this->hasMany(ExpenseLimit::class, 'grade_id');
    }
}
