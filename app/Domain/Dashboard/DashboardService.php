<?php

namespace App\Domain\Dashboard;

use App\Domain\Security\DataScope;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\HrmsNotification;
use App\Models\KpiEntry;
use App\Models\KpiSheet;
use App\Models\User;
use App\Models\WorkflowTask;
use App\Support\Clock;
use App\Support\Dec;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(private DataScope $scope) {}

    public function level(User $user): string
    {
        return match (true) {
            $user->hasRole('hr_admin') => 'hr',
            $user->hasAnyRole(['finance_admin', 'payroll_admin']) => 'finance',
            $user->hasAnyRole(['management', 'auditor']) || ($user->hasRole('system_admin') && $this->scope->seesEveryone($user)) => 'management',
            $user->hasRole('department_head') => 'department',
            $user->hasRole('functional_manager') => 'manager',
            default => 'employee',
        };
    }

    /** @param array{branch_id?: ?int, department_id?: ?int, company_id?: ?int} $units */
    public function data(User $user, array $units = []): array
    {
        $level = $this->level($user);
        $key = 'dash.'.$user->id.'.'.md5(json_encode($units)).'.'.Clock::now()->format('YmdHi');
        $shared = $level === 'employee' ? [] : Cache::remember($key, 30, fn () => json_decode(json_encode($this->team($user, $level, $units)), true));

        return ['level' => $level, 'me' => $this->mine($user)] + $shared;
    }

    public function mine(User $user): array
    {
        $e = $user->employee;
        $base = ['unread' => HrmsNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count(), 'approvals' => WorkflowTask::query()->where('assignee_id', $user->id)->where('status', 'pending')->count()];
        if (! $e) {
            return $base + ['employee' => null];
        }
        $month = Clock::month();
        $days = AttendanceDay::query()->where('employee_id', $e->id)->where('work_date', '>=', "$month-01")->get();
        $sheet = KpiSheet::query()->where('employee_id', $e->id)->where('month', '<=', $month)->orderByDesc('month')->first();
        $last = AttendancePunch::query()->where('employee_id', $e->id)->where('verification_status', '!=', 'rejected')->where('punched_at', '>=', now()->subHours(20))->latest('punched_at')->first();

        return $base + [
            'employee' => ['id' => $e->id, 'name' => $e->full_name, 'code' => $e->employee_code, 'designation' => $e->designation?->name, 'branch' => $e->branch?->name],
            'today' => $days->first(fn ($d) => $d->work_date->toDateString() === Clock::today()), 'last_punch' => $last?->only(['punch_type', 'punched_at', 'geofence_status', 'matched_site']),
            'month' => ['present' => $days->whereIn('status', ['present', 'outdoor_duty', 'wfh'])->count(), 'half_day' => $days->where('status', 'half_day')->count(), 'absent' => $days->whereIn('status', ['absent', 'missing_punch'])->where('work_date', '<', CarbonImmutable::parse(Clock::today()))->count(), 'leave' => $days->where('status', 'leave')->count(), 'late' => $days->where('late_minutes', '>', 0)->count()],
            'leave' => DB::table('leave_balances')->join('leave_types', 'leave_types.id', '=', 'leave_type_id')->where('employee_id', $e->id)->where('year', Clock::financialYear(Clock::today()))->get(['leave_types.name', 'leave_types.code', 'balance', 'pending']),
            'kpi' => $sheet ? $sheet->only(['id', 'month', 'total_score', 'rating', 'status']) + ['pending' => KpiEntry::query()->where('status', 'pending')->whereIn('kpi_sheet_line_id', $sheet->lines()->select('id'))->count(), 'declined' => KpiEntry::query()->where('status', 'declined')->whereNull('note_seen_at')->whereIn('kpi_sheet_line_id', $sheet->lines()->select('id'))->count()] : null,
            'tasks' => DB::table('tasks')->where('owner_id', $e->id)->whereIn('status', ['open', 'in_progress', 'reopened'])->orderBy('due_date')->limit(5)->get(['id', 'title', 'due_date', 'priority', 'progress']),
            'requests' => DB::table('workflow_instances')->where('initiator_id', $user->id)->whereIn('status', ['pending_approval', 'escalated', 'processing'])->latest('id')->limit(5)->get(['id', 'title', 'status', 'subject_type', 'subject_id', 'submitted_at']),
            'announcements' => DB::table('announcements')->where('publish_at', '<=', now())->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($q) => $q->whereNull('branch_ids')->orWhereJsonLength('branch_ids', 0)->orWhereJsonContains('branch_ids', $e->branch_id))
                ->orderByDesc('is_pinned')->orderByDesc('publish_at')->limit(4)->get(['id', 'title', 'publish_at', 'is_pinned']),
        ];
    }

    private function team(User $user, string $level, array $units): array
    {
        $people = function () use ($user, $units): Builder {
            $q = $this->scope->employees($user);
            foreach (['company_id', 'branch_id', 'department_id'] as $u) {
                ($units[$u] ?? null) && $q->where("employees.$u", $units[$u]);
            }

            return $q;
        };
        $working = fn () => $people()->working();
        $ids = fn () => $working()->select('employees.id');
        $today = Clock::today();
        $month = Clock::month();
        $attendance = AttendanceDay::query()->where('work_date', $today)->whereIn('employee_id', $ids())->selectRaw('status, count(*) c, sum(late_minutes > 0) late')->groupBy('status')->get();
        $by = fn (array $s) => (int) $attendance->whereIn('status', $s)->sum('c');
        $strength = $working()->count();
        $out = $by(['outdoor_duty', 'wfh']);
        $leave = max($by(['leave']), DB::table('leave_requests')->where('status', 'approved')->where('from_date', '<=', $today)->where('to_date', '>=', $today)->whereIn('employee_id', $ids())->count());
        $present = $by(['present', 'half_day', 'missing_punch']);
        $exists = fn (string $table) => DB::table($table)->whereIn('employee_id', $ids());

        // KPI figures use the latest month that has scores: the current month is always part-filled.
        $kpiMonth = KpiSheet::query()->whereIn('employee_id', $ids())->where('month', '<=', $month)->where('total_score', '>', 0)->max('month') ?? $month;
        $data = [
            'cards' => [
                ['key' => 'strength', 'label' => 'Employees', 'value' => $strength, 'link' => '/r/employees'],
                ['key' => 'present', 'label' => 'Present', 'value' => $present, 'link' => '/attendance/live'],
                ['key' => 'on_leave', 'label' => 'On leave', 'value' => $leave, 'link' => '/leave/calendar'],
                ['key' => 'field', 'label' => 'On field duty / WFH', 'value' => $out, 'link' => '/attendance/live'],
                ['key' => 'absent', 'label' => 'Not in yet', 'value' => max(0, $strength - $present - $leave - $out), 'link' => '/attendance/live'],
                ['key' => 'late', 'label' => 'Late today', 'value' => (int) $attendance->sum('late'), 'link' => '/attendance/live'],
            ],
            'attendance_trend' => AttendanceDay::query()->whereIn('employee_id', $ids())->where('work_date', '>=', Clock::now()->subDays(13)->toDateString())->where('work_date', '<', $today)->where('day_type', 'working')
                ->selectRaw("work_date, sum(status in ('present','half_day','outdoor_duty','wfh')) present, sum(status = 'leave') on_leave, sum(status in ('absent','missing_punch')) absent")->groupBy('work_date')->orderBy('work_date')->toBase()->get(),
            'kpi_month' => $kpiMonth,
            'kpi_departments' => DB::table('kpi_sheets')->join('employees', 'employees.id', '=', 'kpi_sheets.employee_id')->join('departments', 'departments.id', '=', 'employees.department_id')->whereIn('employees.id', $ids())->where('kpi_sheets.month', $kpiMonth)
                ->selectRaw('departments.name, round(avg(kpi_sheets.rating), 2) rating, round(avg(kpi_sheets.total_score), 1) score, count(distinct employees.id) people')->groupBy('departments.name')->orderByDesc('rating')->get(),
            'kpi_trend' => DB::table('kpi_sheets')->whereIn('employee_id', $ids())->where('month', '<=', $month)->where('month', '>=', Clock::now()->subMonths(11)->format('Y-m'))->selectRaw('month, round(avg(rating), 2) rating, round(avg(total_score), 1) score, count(distinct employee_id) people')->groupBy('month')->orderBy('month')->get(),
            'todo' => array_values(array_filter([
                $this->todo('KPI entries to review', KpiEntry::query()->where('status', 'pending')->whereHas('kpiSheetLine.kpiSheet', fn ($q) => $q->whereIn('employee_id', $ids())->whereIn('status', ['active', 'submitted']))->count(), '/kpi/review'),
                $this->todo('Overdue tasks', DB::table('tasks')->whereIn('owner_id', $ids())->whereIn('status', ['open', 'in_progress', 'reopened'])->where('due_date', '<', $today)->count(), '/r/tasks?filter[due_date][to]='.Clock::now()->subDay()->toDateString()),
                $this->todo('Probation reviews due', DB::table('probation_reviews')->join('probations', 'probations.id', '=', 'probation_id')->whereIn('probations.employee_id', $ids())->whereNull('submitted_at')->where('due_date', '<=', Clock::now()->addDays(7)->toDateString())->count(), '/r/probations'),
                $this->todo('Appraisals in progress', $exists('appraisals')->where('stage', '!=', 'completed')->count(), '/r/appraisals'),
                $this->todo('Escalated approvals', DB::table('workflow_instances')->where('status', 'escalated')->whereIn('employee_id', $ids())->count(), '/r/workflow_definitions', $level !== 'management'),
                $this->todo('Punches to verify', $exists('attendance_punches')->where('verification_status', 'pending')->count(), '/r/attendance_punches?filter[verification_status]=pending'),
                $this->todo('Certificates expiring in 30 days', $exists('certifications')->whereBetween('expires_on', [$today, Clock::now()->addDays(30)->toDateString()])->count(), '/r/certifications'),
            ])),
        ];
        if (in_array($level, ['management', 'hr', 'finance'], true)) {
            $data['branches'] = $working()->join('branches', 'branches.id', '=', 'employees.branch_id')->selectRaw('branches.name, count(*) value')->groupBy('branches.name')->orderByDesc('value')->toBase()->get();
            $data['departments'] = $working()->join('departments', 'departments.id', '=', 'employees.department_id')->selectRaw('departments.name, count(*) value')->groupBy('departments.name')->orderByDesc('value')->limit(12)->toBase()->get();
            $fy = Clock::financialYear($today);
            $label = $fy.'-'.substr((string) ($fy + 1), 2);
            $approved = (int) DB::table('manpower_budgets')->where('financial_year', $label)->sum('approved_headcount');
            $exits = $people()->whereIn('status', ['resigned', 'terminated', 'retired'])->where('last_working_day', '>=', Clock::now()->subYear()->toDateString())->count();
            $data['facts'] = [
                ['label' => 'Approved headcount '.$label, 'value' => $approved ?: null], ['label' => 'Open vacancies', 'value' => DB::table('vacancies')->where('status', 'open')->sum(DB::raw('positions - filled'))],
                ['label' => 'On notice', 'value' => $people()->where('status', 'notice_period')->count()], ['label' => 'Attrition, last 12 months', 'value' => ($strength + $exits) ? Dec::round(Dec::div($exits * 100, $strength + $exits), 1).'%' : null],
                ['label' => 'Compliance due in 10 days', 'value' => DB::table('compliance_filings')->whereIn('status', ['pending', 'overdue'])->where('due_date', '<=', Clock::now()->addDays(10)->toDateString())->count()],
                ['label' => 'Retiring within a year', 'value' => $people()->working()->whereBetween('retirement_date', [$today, Clock::now()->addYear()->toDateString()])->count()],
            ];
            if ($user->allows('field.payroll_reports')) {
                $data['payroll_trend'] = DB::table('payslips')->join('payroll_periods', 'payroll_periods.id', '=', 'payroll_period_id')->whereIn('payslips.employee_id', $people()->select('employees.id'))->selectRaw('month, sum(net_pay) net, sum(ctc_month) cost, count(*) people')->groupBy('month')->orderBy('month')->limit(12)->get();
                $data['facts'][] = ['label' => 'Annual CTC on roll', 'value' => DB::table('employee_salaries')->whereIn('employee_id', $ids())->whereNull('effective_to')->sum('annual_ctc'), 'money' => true];
                $data['facts'][] = ['label' => 'Expense claims to pay', 'value' => DB::table('expense_claims')->where('status', 'approved')->where('payment_status', 'unpaid')->sum(DB::raw('approved_amount - advance_adjusted')), 'money' => true];
                $data['facts'][] = ['label' => 'Loans outstanding', 'value' => DB::table('loans')->where('status', 'active')->sum('outstanding'), 'money' => true];
            }
        } else {
            $status = AttendanceDay::query()->where('work_date', $today)->whereIn('employee_id', $ids())->pluck('status', 'employee_id');
            $rating = KpiSheet::query()->where('month', $kpiMonth)->whereIn('employee_id', $ids())->selectRaw('employee_id, round(avg(rating), 2) r')->groupBy('employee_id')->pluck('r', 'employee_id');
            $data['team'] = $working()->with('designation:id,name')->orderBy('first_name')->limit(60)->get()->map(fn ($e) => ['id' => $e->id, 'name' => $e->full_name, 'designation' => $e->designation?->name,
                'status' => $status[$e->id] ?? 'not_in', 'rating' => $rating[$e->id] ?? null]);
        }

        return $data;
    }

    private function todo(string $label, int $count, string $link, bool $skip = false): ?array
    {
        return $count > 0 && ! $skip ? ['label' => $label, 'count' => $count, 'link' => $link] : null;
    }
}
