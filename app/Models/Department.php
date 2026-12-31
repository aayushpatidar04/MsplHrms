<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends BaseModel
{
    protected $table = 'departments';

    protected $casts = [
        'is_active' => 'boolean',
        'legacy_id' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    public function headEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'head_employee_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class, 'cost_centre_id');
    }

    public function branch(): HasMany
    {
        return $this->hasMany(DepartmentBranch::class, 'department_id');
    }

    public function jobFunctions(): HasMany
    {
        return $this->hasMany(JobFunction::class, 'department_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'department_id');
    }

    public function employeeAssignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class, 'department_id');
    }

    public function workflowDefinitions(): HasMany
    {
        return $this->hasMany(WorkflowDefinition::class, 'department_id');
    }

    public function manpowerRequisitions(): HasMany
    {
        return $this->hasMany(ManpowerRequisition::class, 'department_id');
    }

    public function vacancies(): HasMany
    {
        return $this->hasMany(Vacancy::class, 'department_id');
    }

    public function checklistTemplates(): HasMany
    {
        return $this->hasMany(ChecklistTemplate::class, 'department_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'department_id');
    }

    public function kpiTemplates(): HasMany
    {
        return $this->hasMany(KpiTemplate::class, 'department_id');
    }

    public function kpiSheets(): HasMany
    {
        return $this->hasMany(KpiSheet::class, 'department_id');
    }

    public function incentiveSchemes(): HasMany
    {
        return $this->hasMany(IncentiveScheme::class, 'department_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'department_id');
    }

    public function ticketCategories(): HasMany
    {
        return $this->hasMany(TicketCategory::class, 'department_id');
    }

    public function manpowerBudgets(): HasMany
    {
        return $this->hasMany(ManpowerBudget::class, 'department_id');
    }

    public function revenueFigures(): HasMany
    {
        return $this->hasMany(RevenueFigure::class, 'department_id');
    }
}
