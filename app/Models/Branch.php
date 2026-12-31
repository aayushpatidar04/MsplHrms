<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends BaseModel
{
    protected $table = 'branches';

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'geofence_radius_m' => 'integer',
        'weekly_offs' => 'array',
        'is_active' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function departmentBranch(): HasMany
    {
        return $this->hasMany(DepartmentBranch::class, 'branch_id');
    }

    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class, 'branch_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'branch_id');
    }

    public function employeeAssignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class, 'branch_id');
    }

    public function workflowDefinitions(): HasMany
    {
        return $this->hasMany(WorkflowDefinition::class, 'branch_id');
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class, 'branch_id');
    }

    public function biometricDevices(): HasMany
    {
        return $this->hasMany(BiometricDevice::class, 'branch_id');
    }

    public function leavePolicies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class, 'branch_id');
    }

    public function manpowerRequisitions(): HasMany
    {
        return $this->hasMany(ManpowerRequisition::class, 'branch_id');
    }

    public function vacancies(): HasMany
    {
        return $this->hasMany(Vacancy::class, 'branch_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'branch_id');
    }

    public function trainingSessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class, 'branch_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'branch_id');
    }

    public function manpowerBudgets(): HasMany
    {
        return $this->hasMany(ManpowerBudget::class, 'branch_id');
    }

    public function revenueFigures(): HasMany
    {
        return $this->hasMany(RevenueFigure::class, 'branch_id');
    }

    public function companyEvents(): HasMany
    {
        return $this->hasMany(CompanyEvent::class, 'branch_id');
    }
}
