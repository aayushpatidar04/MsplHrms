<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends BaseModel
{
    use Concerns\EmployeeBehaviour;

    protected $table = 'employees';

    protected $casts = [
        'hierarchy_level' => 'integer',
        'date_of_birth' => 'date:Y-m-d',
        'joining_date' => 'date:Y-m-d',
        'confirmation_date' => 'date:Y-m-d',
        'retirement_date' => 'date:Y-m-d',
        'last_working_day' => 'date:Y-m-d',
        'is_disabled_person' => 'boolean',
        'legacy_id' => 'integer',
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

    public function jobFunction(): BelongsTo
    {
        return $this->belongsTo(JobFunction::class, 'job_function_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'grade_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class, 'cost_centre_id');
    }

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reporting_manager_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class, 'employee_id');
    }

    public function additionalUnits(): HasMany
    {
        return $this->hasMany(EmployeeAdditionalUnit::class, 'employee_id');
    }

    public function reportingLines(): HasMany
    {
        return $this->hasMany(ReportingLine::class, 'employee_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(EmployeeStatusHistory::class, 'employee_id');
    }

    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmployeeEmergencyContact::class, 'employee_id');
    }

    public function educations(): HasMany
    {
        return $this->hasMany(EmployeeEducation::class, 'employee_id');
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(EmployeeExperience::class, 'employee_id');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(EmployeeBankAccount::class, 'employee_id');
    }

    public function statutoryDetails(): HasMany
    {
        return $this->hasMany(EmployeeStatutoryDetail::class, 'employee_id');
    }

    public function workflowInstances(): HasMany
    {
        return $this->hasMany(WorkflowInstance::class, 'employee_id');
    }

    public function shiftRosters(): HasMany
    {
        return $this->hasMany(ShiftRoster::class, 'employee_id');
    }

    public function shiftChangeRequests(): HasMany
    {
        return $this->hasMany(ShiftChangeRequest::class, 'employee_id');
    }

    public function attendancePunches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class, 'employee_id');
    }

    public function attendanceDays(): HasMany
    {
        return $this->hasMany(AttendanceDay::class, 'employee_id');
    }

    public function attendanceRegularizations(): HasMany
    {
        return $this->hasMany(AttendanceRegularization::class, 'employee_id');
    }

    public function outdoorDuties(): HasMany
    {
        return $this->hasMany(OutdoorDuty::class, 'employee_id');
    }

    public function biometricEmployeeMaps(): HasMany
    {
        return $this->hasMany(BiometricEmployeeMap::class, 'employee_id');
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class, 'employee_id');
    }

    public function leaveLedgerEntries(): HasMany
    {
        return $this->hasMany(LeaveLedgerEntry::class, 'employee_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'employee_id');
    }

    public function fieldVisits(): HasMany
    {
        return $this->hasMany(FieldVisit::class, 'employee_id');
    }

    public function interviewPanelists(): HasMany
    {
        return $this->hasMany(InterviewPanelist::class, 'employee_id');
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(Checklist::class, 'employee_id');
    }

    public function probations(): HasMany
    {
        return $this->hasMany(Probation::class, 'employee_id');
    }

    public function confirmationRequests(): HasMany
    {
        return $this->hasMany(ConfirmationRequest::class, 'employee_id');
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(EmployeeSalary::class, 'employee_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'employee_id');
    }

    public function payrollAdjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class, 'employee_id');
    }

    public function travelRequests(): HasMany
    {
        return $this->hasMany(TravelRequest::class, 'employee_id');
    }

    public function expenseClaims(): HasMany
    {
        return $this->hasMany(ExpenseClaim::class, 'employee_id');
    }

    public function expenseAdvances(): HasMany
    {
        return $this->hasMany(ExpenseAdvance::class, 'employee_id');
    }

    public function kpiSheets(): HasMany
    {
        return $this->hasMany(KpiSheet::class, 'employee_id');
    }

    public function appraisals(): HasMany
    {
        return $this->hasMany(Appraisal::class, 'employee_id');
    }

    public function improvementPlans(): HasMany
    {
        return $this->hasMany(ImprovementPlan::class, 'employee_id');
    }

    public function incentiveTargets(): HasMany
    {
        return $this->hasMany(IncentiveTarget::class, 'employee_id');
    }

    public function incentiveTransactions(): HasMany
    {
        return $this->hasMany(IncentiveTransaction::class, 'employee_id');
    }

    public function incentivePayouts(): HasMany
    {
        return $this->hasMany(IncentivePayout::class, 'employee_id');
    }

    public function taskMembers(): HasMany
    {
        return $this->hasMany(TaskMember::class, 'employee_id');
    }

    public function skills(): HasMany
    {
        return $this->hasMany(EmployeeSkill::class, 'employee_id');
    }

    public function trainingNominations(): HasMany
    {
        return $this->hasMany(TrainingNomination::class, 'employee_id');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(Certification::class, 'employee_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class, 'employee_id');
    }

    public function letters(): HasMany
    {
        return $this->hasMany(Letter::class, 'employee_id');
    }

    public function assetRequests(): HasMany
    {
        return $this->hasMany(AssetRequest::class, 'employee_id');
    }

    public function assetAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'employee_id');
    }

    public function assetRecoveries(): HasMany
    {
        return $this->hasMany(AssetRecovery::class, 'employee_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'employee_id');
    }

    public function policyAcknowledgements(): HasMany
    {
        return $this->hasMany(PolicyAcknowledgement::class, 'employee_id');
    }

    public function disciplinaryCases(): HasMany
    {
        return $this->hasMany(DisciplinaryCase::class, 'employee_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(EmployeeMovement::class, 'employee_id');
    }

    public function resignations(): HasMany
    {
        return $this->hasMany(Resignation::class, 'employee_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class, 'employee_id');
    }

    public function recognitions(): HasMany
    {
        return $this->hasMany(Recognition::class, 'employee_id');
    }

    public function surveyResponses(): HasMany
    {
        return $this->hasMany(SurveyResponse::class, 'employee_id');
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(Suggestion::class, 'employee_id');
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class, 'employee_id');
    }

    public function integrationRecords(): HasMany
    {
        return $this->hasMany(IntegrationRecord::class, 'employee_id');
    }
}
