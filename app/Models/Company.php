<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends BaseModel
{
    protected $table = 'companies';

    protected $casts = [
        'fy_start_month' => 'integer',
        'is_active' => 'boolean',
    ];

    public function costCentres(): HasMany
    {
        return $this->hasMany(CostCentre::class, 'company_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'company_id');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'company_id');
    }

    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class, 'company_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'company_id');
    }

    public function workflowDefinitions(): HasMany
    {
        return $this->hasMany(WorkflowDefinition::class, 'company_id');
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class, 'company_id');
    }

    public function attendancePeriods(): HasMany
    {
        return $this->hasMany(AttendancePeriod::class, 'company_id');
    }

    public function leavePolicies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class, 'company_id');
    }

    public function customerSites(): HasMany
    {
        return $this->hasMany(CustomerSite::class, 'company_id');
    }

    public function manpowerRequisitions(): HasMany
    {
        return $this->hasMany(ManpowerRequisition::class, 'company_id');
    }

    public function payrollPeriods(): HasMany
    {
        return $this->hasMany(PayrollPeriod::class, 'company_id');
    }

    public function appraisalCycles(): HasMany
    {
        return $this->hasMany(AppraisalCycle::class, 'company_id');
    }

    public function manpowerBudgets(): HasMany
    {
        return $this->hasMany(ManpowerBudget::class, 'company_id');
    }

    public function revenueFigures(): HasMany
    {
        return $this->hasMany(RevenueFigure::class, 'company_id');
    }

    public function complianceItems(): HasMany
    {
        return $this->hasMany(ComplianceItem::class, 'company_id');
    }
}
