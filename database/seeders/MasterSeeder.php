<?php

namespace Database\Seeders;

use App\Models as M;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Masters every installation needs. Contains no people, salaries or passwords. Safe to run again: existing rows are kept. */
class MasterSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->access();
            $this->organization();
            $this->time();
            $this->payroll();
            $this->performance();
            $this->operations();
            $this->workflows();
            $this->notifications();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param list<string> $keys @param list<list<mixed>> $rows */
    private function rows(string $model, array $keys, array $rows, int $match = 1, array $extra = []): void
    {
        foreach ($rows as $row) {
            $data = array_combine($keys, $row) + $extra;
            $model::query()->firstOrCreate(array_slice($data, 0, $match, true), $data);
        }
    }

    private function access(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $names = collect(array_keys(config('hrms.modules')))->crossJoin(config('hrms.actions'))->map(fn ($p) => implode('.', $p))->merge(config('hrms.field_permissions'));
        $names->each(fn ($n) => Permission::findOrCreate($n, 'web'));
        foreach (config('hrms.roles') as $name => [, $permissions]) {
            $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            // Administrators may have tuned an existing role: only new roles get the defaults.
            if ($role->wasRecentlyCreated || $name === 'system_admin') {
                $role->syncPermissions($permissions === ['*'] ? $names->all() : array_values(array_unique($permissions)));
            }
        }
        $this->rows(M\HierarchyLevel::class, ['level', 'name', 'description'], [[1, 'Management / Directors', 'Authorised organisation-wide access'], [2, 'Department Head', 'Assigned departments and branches'], [3, 'Functional Manager', 'Assigned functions and teams'], [4, 'Executive / Field Engineer', 'Own records']]);
    }

    private function organization(): void
    {
        $company = M\Company::query()->firstOrCreate(['code' => 'MSPL'], ['name' => 'MSPL', 'legal_name' => 'Mahavir Sys Power Pvt. Ltd.', 'city' => 'Mumbai', 'state' => 'Maharashtra']);
        // Faridabad is not in the specification but has people and history in the KPI software.
        $this->rows(M\Branch::class, ['code', 'name', 'city', 'state', 'legacy_name'], [['MUM', 'Mumbai Head Office', 'Mumbai', 'Maharashtra', 'Mumbai'], ['MAH', 'Mahape, Navi Mumbai', 'Navi Mumbai', 'Maharashtra', 'Navi Mumbai'], ['AMD', 'Ahmedabad', 'Ahmedabad', 'Gujarat', 'Ahmedabad'], ['BRD', 'Baroda', 'Vadodara', 'Gujarat', null], ['BLR', 'Bangalore', 'Bengaluru', 'Karnataka', 'Bengaluru'], ['FBD', 'Faridabad', 'Faridabad', 'Haryana', 'Faridabad']], 1, ['company_id' => $company->id, 'weekly_offs' => ['sun']]);
        $this->rows(M\Department::class, ['code', 'name'], [['MGT', 'Management'], ['SAL', 'Sales'], ['SRV', 'Service'], ['SVS', 'Service Sales'], ['AMC', 'AMC'], ['PRJ', 'Projects'], ['BOP', 'Business Operations'], ['PUR', 'Purchase'], ['LOG', 'Logistics'], ['STR', 'Stores'], ['FIN', 'Finance and Accounts'], ['HR', 'Human Resources'], ['ADM', 'Administration'], ['IT', 'Information Technology']], 1, ['company_id' => $company->id]);
        $this->rows(M\Grade::class, ['code', 'name', 'rank', 'notice_days', 'probation_months'], [['G1', 'Executive', 1, 30, 6], ['G2', 'Senior Executive', 2, 30, 6], ['G3', 'Manager', 3, 60, 6], ['G4', 'Head', 4, 90, 6], ['G5', 'Director', 5, 90, 0]]);
        $grade = M\Grade::query()->pluck('id', 'code');
        $this->rows(M\Designation::class, ['code', 'name', 'hierarchy_level', 'grade_id'], [['DIR', 'Director', 1, $grade['G5']], ['HOD', 'Department Head', 2, $grade['G4']], ['MGR', 'Functional Manager', 3, $grade['G3']], ['SEX', 'Sales Executive', 4, $grade['G1']], ['SSE', 'Senior Sales Executive', 4, $grade['G2']], ['FSE', 'Field Service Engineer', 4, $grade['G1']], ['SCO', 'Service Coordinator', 4, $grade['G1']], ['ACC', 'Accounts Executive', 4, $grade['G1']], ['WHE', 'Warehouse Executive', 4, $grade['G1']], ['HRE', 'HR Executive', 4, $grade['G1']], ['ITE', 'IT Executive', 4, $grade['G1']], ['PRE', 'Project Engineer', 4, $grade['G2']]]);
        $sales = M\Department::query()->where('code', 'SAL')->value('id');
        $service = M\Department::query()->where('code', 'SRV')->value('id');
        $this->rows(M\JobFunction::class, ['code', 'name', 'department_id'], [['ENT', 'Enterprise sales', $sales], ['CHN', 'Channel sales', $sales], ['FLD', 'Field service', $service], ['CRD', 'Service coordination', $service]]);
    }

    private function time(): void
    {
        $company = M\Company::query()->where('code', 'MSPL')->value('id');
        $this->rows(M\Shift::class, ['code', 'name', 'type', 'start_time', 'end_time', 'crosses_midnight', 'full_day_minutes', 'half_day_minutes', 'overtime_after_minutes', 'overtime_allowed', 'allowance'], [
            ['GEN', 'General', 'general', '09:30', '18:30', false, 480, 240, 540, false, 0], ['MOR', 'Morning', 'rotational', '07:00', '15:30', false, 450, 240, 510, true, 0], ['EVE', 'Evening', 'rotational', '14:00', '22:30', false, 450, 240, 510, true, 0],
            ['NGT', 'Night', 'night', '22:00', '06:30', true, 450, 240, 510, true, 150], ['FLX', 'Flexible', 'flexible', '10:00', '19:00', false, 480, 240, 540, false, 0], ['SITE', 'Customer site', 'customer_site', '09:00', '18:00', false, 480, 240, 540, true, 0]]);
        // Only fixed-date holidays are seeded. HR adds each year's festival dates from the state lists.
        foreach ([2026, 2027] as $y) {
            foreach ([['Republic Day', "$y-01-26", 'national', null], ['Maharashtra Day', "$y-05-01", 'state', 'Maharashtra'], ['Gujarat Day', "$y-05-01", 'state', 'Gujarat'], ['Independence Day', "$y-08-15", 'national', null], ['Gandhi Jayanti', "$y-10-02", 'national', null], ['Kannada Rajyotsava', "$y-11-01", 'state', 'Karnataka'], ['Haryana Day', "$y-11-01", 'state', 'Haryana'], ['Christmas', "$y-12-25", 'company', null]] as [$name, $date, $type, $state]) {
                M\Holiday::query()->firstOrCreate(['company_id' => $company, 'holiday_date' => $date, 'name' => $name], ['type' => $type, 'state' => $state]);
            }
        }
        foreach ([['CL', 'Casual leave', true, true, null, null, 8, 'monthly', 0, 3, false, 0], ['SL', 'Sick leave', true, true, 2, null, 8, 'monthly', 0, null, false, 0], ['PL', 'Earned / privilege leave', true, true, null, null, 18, 'monthly', 30, null, true, 0], ['CO', 'Compensatory off', true, true, null, null, 0, 'none', 0, null, false, 0], ['LWP', 'Leave without pay', false, true, null, null, 0, 'none', 0, null, false, 0], ['ML', 'Maternity leave', true, false, 0, 'female', 182, 'yearly', 0, null, false, 80], ['PTL', 'Paternity leave', true, false, null, 'male', 5, 'yearly', 0, null, false, 0]] as [$code, $name, $paid, $half, $doc, $gender, $quota, $accrual, $carry, $max, $encash, $service]) {
            $type = M\LeaveType::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_paid' => $paid, 'allow_half_day' => $half, 'requires_document_after_days' => $doc, 'gender' => $gender]);
            M\LeavePolicy::query()->firstOrCreate(['leave_type_id' => $type->id, 'company_id' => $company], ['annual_quota' => $quota, 'accrual' => $accrual, 'max_carry_forward' => $carry, 'max_consecutive_days' => $max, 'encashable' => $encash, 'min_service_days' => $service, 'effective_from' => '2026-04-01']);
        }
    }

    private function payroll(): void
    {
        $this->rows(M\SalaryComponent::class, ['code', 'name', 'type', 'calculation', 'percent', 'percent_of', 'is_wage', 'is_taxable', 'sequence'], [
            ['BASIC', 'Basic salary', 'earning', 'percent', 50, 'CTC', true, true, 1], ['HRA', 'House rent allowance', 'earning', 'percent', 40, 'BASIC', false, true, 2], ['FIXED_BONUS', 'Fixed performance bonus', 'earning', 'fixed', null, null, false, true, 3],
            ['VARIABLE', 'Variable performance bonus (KPI base)', 'earning', 'variable', 10, 'CTC', false, true, 4], ['SPECIAL', 'Special allowance', 'earning', 'remaining', null, null, false, true, 5], ['EMPLOYER', 'Employer statutory contributions', 'employer', 'percent', 13, 'BASIC', false, false, 20]]);
        $c = M\SalaryComponent::query()->pluck('id', 'code');
        $standard = M\SalaryStructure::query()->firstOrCreate(['name' => 'Standard']);
        $this->rows(M\SalaryStructureItem::class, ['salary_component_id', 'percent', 'percent_of'], [[$c['BASIC'], 50, 'CTC'], [$c['HRA'], 40, 'BASIC'], [$c['SPECIAL'], null, null], [$c['EMPLOYER'], 13, 'BASIC']], 1, ['salary_structure_id' => $standard->id]);
        $kpi = M\SalaryStructure::query()->firstOrCreate(['name' => 'Standard with KPI variable pay']);
        foreach ([[$c['BASIC'], 50, 'CTC'], [$c['HRA'], 40, 'BASIC'], [$c['VARIABLE'], 10, 'CTC'], [$c['SPECIAL'], null, null], [$c['EMPLOYER'], 13, 'BASIC']] as [$id, $p, $of]) {
            M\SalaryStructureItem::query()->firstOrCreate(['salary_structure_id' => $kpi->id, 'salary_component_id' => $id], ['percent' => $p, 'percent_of' => $of]);
        }
        if (M\StatutoryRule::query()->doesntExist()) {
            $pf = ['employee_percent' => '12', 'employer_percent' => '12', 'eps_percent' => '8.33', 'edli_percent' => '0.5', 'admin_percent' => '0.5'];
            $r = fn (string $code, ?string $state, string $from, ?string $to, array $config, string $note) => M\StatutoryRule::query()->create(['code' => $code, 'state' => $state, 'effective_from' => $from, 'effective_to' => $to, 'config' => $config, 'source_note' => $note]);
            $r('PF', null, '2014-09-01', '2026-09-16', ['ceiling' => '15000'] + $pf, 'Ceiling before S.O. 5109(E). Confirm rates before use.');
            $r('PF', null, '2026-09-17', null, ['ceiling' => '25000'] + $pf, 'Ceiling raised by Notification S.O. 5109(E) dated 17 Sep 2026. September 2026 itself needs a split calculation outside this table.');
            $r('WAGE_DEFINITION', null, '2025-11-21', null, ['max_excluded_percent' => '50'], 'Labour codes: excluded components above 50% of remuneration are added back to wages.');
            $r('ESIC', null, '2017-01-01', null, ['ceiling' => '21000', 'ceiling_disabled' => '25000', 'employee_percent' => '0.75', 'employer_percent' => '3.25'], 'Ceiling re-notified by S.O. 6339(E), effective 21 Nov 2026. Confirm contribution-period handling.');
            $r('PT', 'Maharashtra', '2023-07-01', null, ['slabs' => [['from' => 0, 'to' => 7500, 'amount' => 0], ['from' => '7500.01', 'to' => 10000, 'amount' => 175], ['from' => '10000.01', 'to' => null, 'amount' => 200, 'february' => 300]], 'slabs_female' => [['from' => 0, 'to' => 25000, 'amount' => 0], ['from' => '25000.01', 'to' => null, 'amount' => 200, 'february' => 300]]], 'Sample: confirm with the Maharashtra PT schedule.');
            $r('PT', 'Gujarat', '2022-04-01', null, ['slabs' => [['from' => 0, 'to' => '11999.99', 'amount' => 0], ['from' => 12000, 'to' => null, 'amount' => 200]]], 'Sample: confirm with the Gujarat PT schedule.');
            $r('PT', 'Karnataka', '2025-04-01', null, ['slabs' => [['from' => 0, 'to' => '24999.99', 'amount' => 0], ['from' => 25000, 'to' => null, 'amount' => 200, 'february' => 300]]], 'Sample: confirm with the Karnataka PT schedule.');
            $r('LWF', 'Maharashtra', '2024-03-18', null, ['months' => [6, 12], 'employee' => '25', 'employer' => '75'], 'Sample: confirm.');
            $r('LWF', 'Gujarat', '2020-01-01', null, ['months' => [6, 12], 'employee' => '6', 'employer' => '12'], 'Sample: confirm.');
            $r('LWF', 'Karnataka', '2025-01-01', null, ['months' => [12], 'employee' => '50', 'employer' => '100'], 'Sample: confirm.');
            $r('TDS', null, '2025-04-01', null, ['regime' => 'new', 'standard_deduction' => '75000', 'slabs' => [['from' => 0, 'to' => 400000, 'percent' => 0], ['from' => 400000, 'to' => 800000, 'percent' => 5], ['from' => 800000, 'to' => 1200000, 'percent' => 10], ['from' => 1200000, 'to' => 1600000, 'percent' => 15], ['from' => 1600000, 'to' => 2000000, 'percent' => 20], ['from' => 2000000, 'to' => 2400000, 'percent' => 25], ['from' => 2400000, 'to' => null, 'percent' => 30]], 'rebate_income_limit' => '1200000', 'rebate_max' => '60000', 'cess_percent' => '4'], 'New regime, unchanged for FY 2026-27. Surcharge above 50 lakh is not calculated.');
            $r('GRATUITY', null, '2025-11-21', null, ['min_months' => 60, 'min_months_fixed_term' => 12, 'days_per_year' => 15, 'month_days' => 26, 'maximum' => '2000000'], 'Confirm eligibility rules with counsel.');
            $r('BONUS', null, '2025-11-21', null, ['minimum_percent' => '8.33', 'maximum_percent' => '20', 'wage_limit' => '21000', 'calculation_ceiling' => '7000'], 'Reference only: annual bonus is paid through payroll adjustments.');
        }
        $company = M\Company::query()->where('code', 'MSPL')->value('id');
        $this->rows(M\ComplianceItem::class, ['name', 'code', 'state', 'frequency', 'due_day', 'due_month_offset'], [['PF payment and ECR', 'PF', null, 'monthly', 15, 1], ['ESIC contribution', 'ESIC', null, 'monthly', 15, 1], ['TDS on salaries: payment', 'TDS', null, 'monthly', 7, 1], ['TDS quarterly statement', 'TDS', null, 'quarterly', 31, 1], ['Professional tax: Maharashtra', 'PT', 'Maharashtra', 'monthly', 31, 1], ['Professional tax: Gujarat', 'PT', 'Gujarat', 'monthly', 15, 1], ['Professional tax: Karnataka', 'PT', 'Karnataka', 'monthly', 20, 1], ['Labour welfare fund: Maharashtra', 'LWF', 'Maharashtra', 'half_yearly', 15, 1]], 1, ['company_id' => $company]);
        $this->rows(M\LoanType::class, ['code', 'name', 'is_salary_advance', 'max_amount', 'max_instalments', 'interest_percent'], [['ADV', 'Salary advance', true, 50000, 3, 0], ['PER', 'Personal loan', false, 200000, 24, 0], ['EMG', 'Emergency loan', false, 100000, 12, 0]]);
    }

    private function performance(): void
    {
        $scheme = M\KpiRatingScheme::query()->firstOrCreate(['name' => 'Standard rating (from KPI software)'], ['is_default' => true]);
        // Bands are exactly those in the KPI software. Payout percentages are a starting point for Management to set.
        $this->rows(M\KpiRatingBand::class, ['min_score', 'max_score', 'rating', 'payout_percent', 'label'], [[0, 50, 0, 0, 'Below expectation'], [50, 70, 1.99, 0, 'Needs improvement'], [70, 80, 2.99, 50, 'Developing'], [80, 90, 3.99, 75, 'Good'], [90, 95, 4.49, 90, 'Very good'], [95, null, 5, 100, 'Outstanding']], 1, ['kpi_rating_scheme_id' => $scheme->id]);
        $template = M\KpiTemplate::query()->firstOrCreate(['name' => 'Sales Executive (standard)'], ['kpi_rating_scheme_id' => $scheme->id, 'designation_id' => M\Designation::query()->where('code', 'SEX')->value('id'), 'department_id' => M\Department::query()->where('code', 'SAL')->value('id')]);
        if ($template->items()->doesntExist()) {
            foreach ([['Core Revenue', 'Sales revenue booked', '₹', 45], ['Activity', 'Customer visits completed', 'visits', 20], ['Quality', 'Quotations converted', 'orders', 20], ['Growth', 'New customers added', 'customers', 15]] as $i => [$category, $name, $unit, $weight]) {
                $p = M\KpiParameter::query()->firstOrCreate(['name' => $name, 'legacy_id' => null], ['unit' => $unit]);
                $template->items()->create(['kpi_parameter_id' => $p->id, 'category' => $category, 'weightage' => $weight, 'sequence' => $i + 1]);
            }
        }
        $this->rows(M\Competency::class, ['name', 'category'], [['Customer focus', 'Behaviour'], ['Teamwork', 'Behaviour'], ['Ownership', 'Behaviour'], ['Communication', 'Behaviour'], ['Technical knowledge', 'Skill'], ['Safety', 'Skill']]);
        $incentive = M\IncentiveScheme::query()->firstOrCreate(['code' => 'REV-STD'], ['name' => 'Revenue incentive (sample)', 'basis' => 'revenue', 'effective_from' => '2026-04-01', 'min_target_percent' => 80, 'collection_required' => true, 'collection_percent' => 100, 'calculation' => 'slab_flat', 'is_active' => false]);
        $this->rows(M\IncentiveSlab::class, ['min_value', 'max_value', 'rate_percent'], [[0, 1000000, 0.25], [1000000, 2500000, 0.5], [2500000, null, 0.75]], 1, ['incentive_scheme_id' => $incentive->id]);
    }

    private function operations(): void
    {
        $this->rows(M\ExpenseCategory::class, ['code', 'name', 'is_per_km', 'rate_per_km', 'requires_receipt', 'receipt_above'], [['CONV', 'Local conveyance', false, null, false, 0], ['KM2', 'Two-wheeler, per km', true, 4, false, 0], ['KM4', 'Four-wheeler, per km', true, 10, false, 0], ['TRV', 'Outstation travel', false, null, true, 0], ['HTL', 'Hotel', false, null, true, 0], ['FOOD', 'Food', false, null, true, 200], ['TOLL', 'Toll and parking', false, null, true, 100], ['MOB', 'Mobile', false, null, true, 0], ['OTH', 'Other', false, null, true, 0]]);
        $this->rows(M\AssetCategory::class, ['code', 'name', 'needs_calibration'], [['LAP', 'Laptop', false], ['MOB', 'Mobile phone', false], ['SIM', 'SIM card', false], ['TOOL', 'Tools', false], ['MTR', 'Multimeter', true], ['SAFE', 'Safety equipment', false], ['UNI', 'Uniform', false], ['VEH', 'Vehicle', false], ['LIC', 'Software licence', false]]);
        $this->rows(M\DocumentCategory::class, ['code', 'name', 'is_confidential', 'is_mandatory', 'has_expiry'], [['PAN', 'PAN card', true, true, false], ['AADH', 'Aadhaar (masked)', true, true, false], ['EDU', 'Education certificate', false, true, false], ['EXP', 'Previous employment', false, false, false], ['BANK', 'Bank proof', true, true, false], ['DL', 'Driving licence', false, false, true], ['MED', 'Medical', true, false, false], ['OTH', 'Other', false, false, false]]);
        $this->rows(M\TicketCategory::class, ['code', 'name', 'tat_hours', 'is_confidential'], [['HR', 'HR query', 24, false], ['PAY', 'Payroll query', 48, false], ['IT', 'IT support', 8, false], ['ADM', 'Administration', 24, false], ['GRV', 'Grievance (confidential)', 72, true], ['POSH', 'Workplace complaint (confidential)', 24, true]]);
        $on = M\ChecklistTemplate::query()->firstOrCreate(['type' => 'onboarding', 'name' => 'Standard onboarding']);
        $off = M\ChecklistTemplate::query()->firstOrCreate(['type' => 'exit', 'name' => 'Standard exit clearance']);
        $item = fn (M\ChecklistTemplate $t, array $rows) => $t->items()->exists() ?: collect($rows)->each(fn ($r, $i) => $t->items()->create(['title' => $r[0], 'owner_type' => $r[1], 'owner_value' => $r[2], 'due_offset_days' => $r[3], 'requires_evidence' => $r[4] ?? false, 'sequence' => $i + 1]));
        $item($on, [['Collect identity, education and previous employment documents', 'role', 'hr_admin', 0, true], ['Issue appointment letter', 'role', 'hr_admin', 0], ['Record bank account and statutory details', 'role', 'hr_admin', 2], ['Create e-mail and software access', 'role', 'it_admin', 0], ['Issue assets', 'role', 'it_admin', 1], ['Induction', 'role', 'hr_admin', 1], ['Accept company policies', 'employee', null, 3], ['Accept job description', 'employee', null, 3], ['Assign KPI', 'reporting_manager', null, 7], ['Assign initial training', 'reporting_manager', null, 7], ['Confirm onboarding is complete', 'role', 'hr_admin', 15]]);
        $item($off, [['Hand over work and documents', 'employee', null, -3, true], ['Hand over customers', 'reporting_manager', null, -3], ['Return company assets', 'role', 'it_admin', 0], ['Revoke e-mail and software access', 'role', 'it_admin', 0], ['Finance clearance', 'role', 'finance_admin', 0], ['Exit interview', 'role', 'hr_admin', -1], ['Raise replacement request if needed', 'reporting_manager', null, 0]]);
        $close = "\n\nWe wish you success.";
        $this->rows(M\LetterTemplate::class, ['code', 'name', 'subject', 'body', 'requires_acknowledgement'], [
            ['OFFER', 'Offer letter', 'Offer of employment', "Dear {employee_name},\n\nWe are pleased to offer you the position of {designation} at our {branch} office with an annual cost to company of ₹{annual_ctc}. Your proposed joining date is {joining_date}.\n\nPlease confirm your acceptance.$close", false],
            ['APPOINTMENT', 'Appointment letter', 'Appointment as {designation}', "Dear {employee_name},\n\nYou are appointed as {designation} in {department}, {branch}, with effect from {joining_date}. Your employee code is {employee_code}.$close", true],
            ['CONFIRMATION', 'Confirmation letter', 'Confirmation of employment', "Dear {employee_name},\n\nYou have completed your probation. Your employment as {designation} is confirmed with effect from {confirmation_date}.$close", true],
            ['INCREMENT', 'Increment letter', 'Revision of salary', "Dear {employee_name},\n\nYour salary has been revised. The revised structure is available in your profile and is confidential.$close", true],
            ['PROMOTION', 'Promotion letter', 'Promotion', "Dear {employee_name},\n\nWe are pleased to inform you of your promotion to {designation}.$close", true],
            ['TRANSFER', 'Transfer letter', 'Transfer', "Dear {employee_name},\n\nYou are transferred to {department}, {branch}, with effect from {effective_date}.$close", true],
            ['WARNING', 'Warning letter', 'Written warning', "Dear {employee_name},\n\nThis letter records a formal warning concerning: {details}. Please treat this seriously and speak to HR if you wish to respond.", true],
            ['RELIEVING', 'Relieving letter', 'Relieving letter', "Dear {employee_name},\n\nYou are relieved from your duties as {designation} at the close of work on {last_working_day}.$close", false],
            ['EXPERIENCE', 'Experience letter', 'To whom it may concern', 'This is to certify that {employee_name} (employee code {employee_code}) worked with {company} as {designation} from {joining_date} to {last_working_day}.', false],
            ['EMPLOYMENT', 'Employment certificate', 'To whom it may concern', 'This is to certify that {employee_name} (employee code {employee_code}) is employed with {company} as {designation} since {joining_date}.', false]]);
        $this->rows(M\Integration::class, ['code', 'name'], [['onehash_crm', 'OneHash CRM'], ['stms', 'STMS (service tickets)'], ['sap_b1', 'SAP Business One'], ['pems', 'Project Execution Management System'], ['biometric', 'Biometric devices']]);
    }

    private function workflows(): void
    {
        $names = ['reporting_manager' => 'Reporting manager', 'department_head' => 'Department head', 'management' => 'Management', 'role' => 'Authorised role'];
        foreach (config('hrms.workflows') as $type => [, $label, $chain, $final]) {
            if (M\WorkflowDefinition::query()->where('request_type', $type)->exists()) {
                continue;
            }
            $d = M\WorkflowDefinition::query()->create(['request_type' => $type, 'name' => "$label: standard", 'version' => 1]);
            foreach ($chain as $i => $step) {
                M\WorkflowStep::query()->create(['workflow_definition_id' => $d->id, 'sequence' => $i + 1, 'name' => isset($step[1]) ? config("hrms.roles.$step[1].0") : $names[$step[0]], 'approver_type' => $step[0], 'approver_value' => $step[1] ?? null, 'deadline_hours' => 48]);
            }
            $final && M\WorkflowStep::query()->create(['workflow_definition_id' => $d->id, 'sequence' => count($chain) + 1, 'name' => 'Processing: '.config("hrms.roles.$final.0"), 'approver_type' => 'role', 'approver_value' => $final, 'is_final_processing' => true, 'deadline_hours' => 72]);
        }
    }

    private function notifications(): void
    {
        // event => [category, priority, title, body, extra channels]. Never put salary, bank, medical or disciplinary detail here.
        $events = [
            'attendance.late' => ['attendance', 'low', 'Late arrival', '{employee} arrived {minutes} minutes after shift start.', []],
            'attendance.missing' => ['attendance', 'normal', 'Attendance missing', '{employee}: attendance for {date} is missing or incomplete.', ['push']],
            'workflow.pending' => ['approvals', 'high', 'Approval needed', '{title}', ['push', 'email']],
            'workflow.reminder' => ['approvals', 'high', 'Reminder: approval waiting', '{title}', ['push']],
            'workflow.escalated' => ['approvals', 'critical', 'Escalated approval', '{title} has passed its deadline.', ['push', 'email']],
            'workflow.approved' => ['approvals', 'normal', 'Approved', '{title}', ['push', 'email']],
            'workflow.rejected' => ['approvals', 'high', 'Not approved', '{title}. {comments}', ['push', 'email']],
            'workflow.returned' => ['approvals', 'high', 'Returned for correction', '{title}. {comments}', ['push', 'email']],
            'workflow.clarification' => ['approvals', 'high', 'Question about your request', '{title}: {comments}', ['push', 'email']],
            'kpi.assigned' => ['kpi', 'normal', 'KPI targets set', 'Your KPI targets for {month} are ready.', ['push']],
            'kpi.declined' => ['kpi', 'high', 'KPI entry declined', '{parameter}, {date}: {note}', ['push', 'email']],
            'kpi.approved' => ['kpi', 'normal', 'KPI approved', 'Your KPI for {month} is approved with a rating of {rating}.', ['push']],
            'kpi.pending' => ['kpi', 'normal', 'KPI to complete', '{employee}: the KPI sheet for {month} is not closed yet.', ['push']],
            'kpi.daily_summary' => ['kpi', 'normal', 'KPI entries submitted on {date}', '{count} people submitted entries: {names}', ['email']],
            'expense.paid' => ['expenses', 'normal', 'Expense paid', '{title} has been paid.', ['push']],
            'payroll.payslip' => ['payroll', 'normal', 'Payslip available', 'Your payslip for {month} is available in the app.', ['push', 'email']],
            'task.assigned' => ['tasks', 'normal', 'New task', '{title}, due {date}', ['push']],
            'task.overdue' => ['tasks', 'high', 'Task overdue', '{title} ({employee}) was due on {date}.', ['push']],
            'ticket.assigned' => ['helpdesk', 'normal', 'Ticket assigned', '{number}: {subject}', ['push']],
            'ticket.resolved' => ['helpdesk', 'normal', 'Ticket resolved', '{number} is resolved. Please confirm.', ['push']],
            'ticket.escalated' => ['helpdesk', 'critical', 'Ticket overdue', '{number} has passed its turnaround time.', ['push']],
            'interview.scheduled' => ['recruitment', 'normal', 'Interview scheduled', '{round} on {date}', ['push', 'email']],
            'probation.due' => ['probation', 'normal', 'Probation review due', '{employee}: {mark}-day review due {date}.', ['push', 'email']],
            'appraisal.due' => ['appraisal', 'normal', 'Appraisal due', '{employee}: appraisal due {date}.', ['push']],
            'certification.expiring' => ['training', 'normal', 'Certificate expiring', '{name} ({employee}) expires on {date}.', ['push']],
            'asset.assigned' => ['assets', 'normal', 'Asset issued to you', '{asset}. Please acknowledge receipt.', ['push']],
            'asset.return_due' => ['assets', 'normal', 'Asset return due', '{asset} is due back on {date}.', ['push']],
            'asset.calibration_due' => ['assets', 'normal', 'Calibration due', '{asset}: {date}', []],
            'checklist.assigned' => ['onboarding', 'normal', 'Checklist item for you', '{title} ({employee})', ['push']],
            'policy.published' => ['policies', 'normal', 'New policy', '{title}. Please read and accept.', ['push', 'email']],
            'policy.pending' => ['policies', 'normal', 'Policy waiting for you', 'Please read and accept: {title}', ['push']],
            'announcement.published' => ['announcements', 'normal', 'Announcement', '{title}', ['push']],
            'recognition.received' => ['announcements', 'normal', 'You were appreciated', '{title}', ['push']],
            'engagement.birthday' => ['announcements', 'low', 'Happy birthday, {name}!', 'Everyone at MSPL wishes you a wonderful year.', ['push']],
            'engagement.anniversary' => ['announcements', 'low', 'Happy work anniversary, {name}!', 'Thank you for {years} years with us.', ['push']],
            'document.letter' => ['documents', 'normal', 'New letter', '{letter} is available.', ['push', 'email']],
            'compliance.due' => ['compliance', 'high', 'Compliance deadline', '{item} for {period} is due on {date}.', ['email']],
            'report.ready' => ['reports', 'low', 'Report ready', '{title}', []],
        ];
        foreach ($events as $event => [$category, $priority, $title, $body, $channels]) {
            foreach (['in_app', ...$channels] as $channel) {
                M\NotificationTemplate::query()->firstOrCreate(['event' => $event, 'channel' => $channel], ['category' => $category, 'priority' => $priority, 'title' => $title, 'body' => $body]);
            }
        }
    }
}
