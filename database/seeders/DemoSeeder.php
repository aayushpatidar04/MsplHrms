<?php

namespace Database\Seeders;

use App\Domain\Attendance\AttendanceService;
use App\Domain\Kpi\KpiService;
use App\Domain\Leave\LeaveService;
use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Resources\RecordActions;
use App\Domain\Resources\ResourceService;
use App\Domain\Security\ReportingService;
use App\Models as M;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/** Fictional people for training and testing. Refuses to run in production. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demonstration data must never be loaded into production.');
        }
        $this->call(MasterSeeder::class);
        $password = env('HRMS_DEMO_PASSWORD') ?: Str::password(14, symbols: false);
        $company = M\Company::query()->first();
        $branch = M\Branch::query()->pluck('id', 'code');
        $dept = M\Department::query()->pluck('id', 'code');
        $desig = M\Designation::query()->get()->keyBy('code');
        foreach (['MUM' => [18.9402, 72.8356], 'MAH' => [19.1136, 73.0130], 'AMD' => [23.0225, 72.5714], 'BRD' => [22.3072, 73.1812], 'BLR' => [12.9716, 77.5946], 'FBD' => [28.4089, 77.3178]] as $code => [$lat, $lng]) {
            M\Branch::query()->where('code', $code)->update(['latitude' => $lat, 'longitude' => $lng]);
        }
        // code => [first, last, branch, department, designation, level, category, manager, login, role, annual CTC, gender]
        $people = [
            'D001' => ['Arvind', 'Kulkarni', 'MUM', 'MGT', 'DIR', 1, 'office', null, 'management', 'management', 3600000, 'male'], 'D002' => ['Meera', 'Nambiar', 'MUM', 'HR', 'HRE', 2, 'office', 'D001', 'hr', 'hr_admin', 1200000, 'female'],
            'D003' => ['Sanjay', 'Bhatt', 'MUM', 'FIN', 'HOD', 2, 'office', 'D001', 'finance', 'finance_admin', 1500000, 'male'], 'D004' => ['Rohit', 'Deshmukh', 'MUM', 'SAL', 'HOD', 2, 'office', 'D001', 'head', 'department_head', 1800000, 'male'],
            'D005' => ['Kavita', 'Joshi', 'MUM', 'SAL', 'MGR', 3, 'office', 'D004', 'manager', 'functional_manager', 960000, 'female'], 'D006' => ['Imran', 'Khan', 'MUM', 'SAL', 'SEX', 4, 'sales', 'D005', 'executive', 'executive', 420000, 'male'],
            'D007' => ['Pooja', 'Rane', 'MUM', 'SAL', 'SEX', 4, 'sales', 'D005', null, 'executive', 390000, 'female'], 'D008' => ['Vikram', 'Solanki', 'AMD', 'SRV', 'HOD', 2, 'office', 'D001', 'servicehead', 'department_head', 1400000, 'male'],
            'D009' => ['Nisha', 'Patel', 'AMD', 'SRV', 'MGR', 3, 'office', 'D008', null, 'functional_manager', 840000, 'female'], 'D010' => ['Suresh', 'Yadav', 'AMD', 'SRV', 'FSE', 4, 'field_service', 'D009', 'engineer', 'field_engineer', 300000, 'male'],
            'D011' => ['Anil', 'More', 'AMD', 'SRV', 'FSE', 4, 'field_service', 'D009', null, 'field_engineer', 288000, 'male'], 'D012' => ['Farah', 'Shaikh', 'MUM', 'FIN', 'ACC', 4, 'office', 'D003', 'payroll', 'payroll_admin', 480000, 'female'],
            'D013' => ['Deepak', 'Rao', 'BLR', 'SAL', 'SSE', 4, 'sales', 'D004', null, 'executive', 540000, 'male'], 'D014' => ['Lata', 'Iyer', 'BLR', 'SRV', 'SCO', 4, 'office', 'D008', null, 'executive', 330000, 'female'],
            'D015' => ['Ganesh', 'Pawar', 'MAH', 'STR', 'WHE', 4, 'warehouse', 'D001', null, 'executive', 240000, 'male'], 'D016' => ['Ritu', 'Saxena', 'MUM', 'IT', 'ITE', 4, 'office', 'D001', 'it', 'it_admin', 660000, 'female'],
        ];
        $made = [];
        foreach ($people as $code => [$first, $last, $b, $d, $g, $level, $category, $manager, $login, $role, $ctc, $gender]) {
            if ($existing = M\Employee::query()->where('employee_code', $code)->first()) {
                $made[$code] = $existing;

                continue;
            }
            $e = M\Employee::query()->create(['company_id' => $company->id, 'branch_id' => $branch[$b], 'department_id' => $dept[$d], 'designation_id' => $desig[$g]->id, 'grade_id' => $desig[$g]->grade_id, 'hierarchy_level' => $level, 'employee_code' => $code, 'first_name' => $first, 'last_name' => $last, 'gender' => $gender, 'joining_date' => '2024-04-01', 'date_of_birth' => '1990-06-15', 'employment_category' => $category, 'status' => 'confirmed', 'work_email' => Str::lower("$first.$last@example.com")]);
            app(LifecycleService::class)->onEmployeeCreated($e);
            $manager && app(ReportingService::class)->setManager($e, $made[$manager]->id, '2024-04-01');
            $structure = M\SalaryStructure::query()->where('name', in_array($d, ['SAL', 'SRV'], true) ? 'Standard with KPI variable pay' : 'Standard')->value('id');
            app(LifecycleService::class)->reviseSalary($e, (string) $ctc, '2024-04-01', 'Joining', $structure);
            M\EmployeeStatutoryDetail::query()->create(['employee_id' => $e->id]);
            M\EmployeeBankAccount::query()->create(['employee_id' => $e->id, 'bank_name' => 'Example Bank', 'account_holder' => "$first $last", 'account_number' => '00000000'.substr($code, 1), 'ifsc' => 'EXMP0000001']);
            $made[$code] = $e;
            if ($login) {
                $u = M\User::query()->create(['name' => $e->full_name, 'email' => "$login@example.com", 'password' => $password, 'employee_id' => $e->id]);
                $u->assignRole($role);
                in_array($role, ['management', 'hr_admin', 'finance_admin', 'payroll_admin'], true) && $u->dataScopes()->create(['scope_type' => 'company_all']);
            }
        }
        M\Department::query()->where('code', 'SAL')->update(['head_employee_id' => $made['D004']->id]);
        M\Department::query()->where('code', 'SRV')->update(['head_employee_id' => $made['D008']->id]);
        M\Department::query()->where('code', 'FIN')->update(['head_employee_id' => $made['D003']->id]);
        $system = M\User::query()->firstOrCreate(['email' => 'admin@example.com'], ['name' => 'System Administrator', 'password' => $password]);
        $system->assignRole('system_admin');
        $system->dataScopes()->firstOrCreate(['scope_type' => 'company_all']);
        $this->activity($made);
        $this->command?->info("Demo logins (password: $password): admin, management, hr, finance, payroll, head, manager, executive, servicehead, engineer, it @example.com");
    }

    private function activity(array $people): void
    {
        $attendance = app(AttendanceService::class);
        mt_srand(7);
        $today = CarbonImmutable::parse(Clock::today());
        foreach ($people as $e) {
            if (M\AttendancePunch::query()->where('employee_id', $e->id)->exists()) {
                continue;
            }
            $e = $e->refresh()->load('branch');
            for ($d = $today->subDays(45); $d->lt($today); $d = $d->addDay()) {
                if ($attendance->dayType($e, $d->toDateString()) !== 'working' || mt_rand(1, 100) <= 4) {
                    continue;
                }
                foreach ([['in', $d->setTime(9, mt_rand(10, 48))], ['out', $d->setTime(18, mt_rand(20, 59))]] as [$type, $at]) {
                    $utc = CarbonImmutable::parse($at->toDateTimeString(), Clock::tz())->utc();
                    M\AttendancePunch::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $e->id, 'punch_type' => $type, 'source' => $e->employment_category === 'field_service' ? 'customer_site' : 'web', 'punched_at' => $utc, 'server_received_at' => $utc, 'geofence_status' => 'not_checked']);
                }
            }
        }
        for ($d = $today->subDays(45); $d->lte($today); $d = $d->addDay()) {
            $attendance->reconcile($d->toDateString());
        }
        foreach (['04', '05', '06', '07', '08', '09', '10', '11', '12'] as $m) {
            app(LeaveService::class)->accrue("{$today->year}-$m-01");
        }
        $template = M\KpiTemplate::query()->where('name', 'Sales Executive (standard)')->with('items')->first();
        $kpi = app(KpiService::class);
        foreach ([$today->subMonth()->format('Y-m'), $today->format('Y-m')] as $month) {
            if (M\KpiSheet::query()->where('month', $month)->exists()) {
                continue;
            }
            $values = $template->items->values()->mapWithKeys(fn ($i, $n) => [$i->id => ['target' => ['2,500,000', '20', '10', '5'][$n], 'weightage' => $i->weightage]])->all();
            $kpi->assign($template, [$people['D006']->id, $people['D007']->id, $people['D013']->id], $month, $values);
            foreach (M\KpiSheet::query()->with('lines')->where('month', $month)->get() as $sheet) {
                foreach ($sheet->lines as $n => $line) {
                    foreach ([3, 8, 14, 21] as $day) {
                        $date = CarbonImmutable::parse("$month-$day");
                        if ($date->lte($today)) {
                            M\KpiEntry::query()->create(['kpi_sheet_line_id' => $line->id, 'day' => $day, 'entry_date' => $date->toDateString(), 'value' => (string) [mt_rand(400, 750) * 1000, mt_rand(4, 6), mt_rand(2, 3), 1][$n], 'status' => $day < 21 || $month < $today->format('Y-m') ? 'approved' : 'pending', 'submitted_at' => now()]);
                        }
                    }
                }
                $kpi->recalculate($sheet);
            }
        }
        if (M\Announcement::query()->doesntExist()) {
            $hr = M\User::query()->where('email', 'hr@example.com')->first();
            auth()->setUser($hr);
            $service = app(ResourceService::class);
            $service->save($hr, 'announcements', ['title' => 'Welcome to MSPL HRMS', 'body' => 'Attendance, leave, KPI, expenses and payslips are now in one place.', 'publish_at' => now()->toDateTimeString(), 'is_pinned' => true]);
            $service->save($hr, 'policies', ['code' => 'LEAVE', 'title' => 'Leave policy', 'version' => 1, 'content' => 'Apply for planned leave at least three working days in advance.', 'effective_from' => Clock::today(), 'is_mandatory' => true, 'status' => 'draft']);
            $exec = M\User::query()->where('email', 'executive@example.com')->first();
            $leave = $service->save($exec, 'leave_requests', ['leave_type_id' => M\LeaveType::query()->where('code', 'CL')->value('id'), 'from_date' => $today->addDays(8)->next('Tuesday')->toDateString(), 'to_date' => $today->addDays(8)->next('Tuesday')->toDateString(), 'reason' => 'Family function']);
            $service->submit($exec, 'leave_requests', $leave);
            $service->save($hr, 'tasks', ['title' => 'Update customer visit plan', 'owner_id' => $people['D006']->id, 'priority' => 'high', 'due_date' => $today->addDays(4)->toDateString()]);
            $asset = $service->save($hr, 'assets', ['asset_category_id' => M\AssetCategory::query()->where('code', 'LAP')->value('id'), 'branch_id' => $people['D006']->branch_id, 'asset_code' => 'LAP-001', 'name' => 'Laptop 14 inch', 'serial_number' => 'EX-0001']);
            app(RecordActions::class)->run($hr, 'assets', $asset->refresh(), 'assign', ['employee_id' => $people['D006']->id]);
            auth()->forgetGuards();
        }
    }
}
