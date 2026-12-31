<?php

namespace App\Domain\Reports;

use App\Domain\Security\DataScope;
use App\Models\User;
use App\Support\Clock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Report catalogue. Every query starts from employees the user may see (or needs a stated permission),
 * so the screen, Excel, PDF and scheduled versions cannot disagree about access.
 */
class ReportService
{
    /** key => [title, permission, columns (heading => format)] */
    public const REPORTS = [
        'employee_master' => ['Employee master', 'employees.view', ['Code' => '', 'Name' => '', 'Branch' => '', 'Department' => '', 'Designation' => '', 'Joining date' => 'date', 'Status' => '', 'Phone' => '', 'Work e-mail' => '']],
        'branch_strength' => ['Branch employees', 'employees.view', ['Branch' => '', 'Working' => 'int', 'On notice' => 'int', 'Office' => 'int', 'Field' => 'int']],
        'department_strength' => ['Department employees', 'employees.view', ['Department' => '', 'Branch' => '', 'Working' => 'int', 'On notice' => 'int']],
        'attendance_daily' => ['Daily attendance', 'attendance.view', ['Date' => 'date', 'Code' => '', 'Name' => '', 'Branch' => '', 'Status' => '', 'In' => 'time', 'Out' => 'time', 'Worked (min)' => 'int', 'Late (min)' => 'int']],
        'attendance_monthly' => ['Monthly attendance', 'attendance.view', ['Code' => '', 'Name' => '', 'Department' => '', 'Present' => 'int', 'Half days' => 'int', 'Leave' => 'int', 'Absent' => 'int', 'Offs & holidays' => 'int', 'Payable days' => 'num']],
        'late_attendance' => ['Late attendance', 'attendance.view', ['Date' => 'date', 'Code' => '', 'Name' => '', 'Department' => '', 'In' => 'time', 'Late (min)' => 'int']],
        'missing_punch' => ['Missing punches', 'attendance.view', ['Date' => 'date', 'Code' => '', 'Name' => '', 'Department' => '', 'In' => 'time']],
        'overtime' => ['Overtime', 'attendance.view', ['Code' => '', 'Name' => '', 'Department' => '', 'Days' => 'int', 'Overtime (min)' => 'int']],
        'leave_balance' => ['Leave balance', 'leave.view', ['Code' => '', 'Name' => '', 'Leave type' => '', 'Year' => 'int', 'Balance' => 'num', 'Pending' => 'num']],
        'leave_utilization' => ['Leave utilisation', 'leave.view', ['Code' => '', 'Name' => '', 'Department' => '', 'Leave type' => '', 'Requests' => 'int', 'Days taken' => 'num']],
        'payroll_register' => ['Payroll register', 'field.payroll_reports', ['Month' => '', 'Code' => '', 'Name' => '', 'Branch' => '', 'Payable days' => 'num', 'Gross' => 'money', 'Deductions' => 'money', 'Net pay' => 'money', 'Employer cost' => 'money']],
        'payroll_components' => ['Salary register by component', 'field.payroll_reports', ['Month' => '', 'Component' => '', 'Type' => '', 'Employees' => 'int', 'Amount' => 'money']],
        'statutory_register' => ['Statutory deductions register', 'field.payroll_reports', ['Month' => '', 'Code' => '', 'Name' => '', 'PF' => 'money', 'Employer PF' => 'money', 'EPS' => 'money', 'ESIC' => 'money', 'Employer ESIC' => 'money', 'PT' => 'money', 'TDS' => 'money', 'LWF' => 'money']],
        'salary_comparison' => ['Salary comparison (this month v previous)', 'field.payroll_reports', ['Code' => '', 'Name' => '', 'Previous net' => 'money', 'Current net' => 'money', 'Difference' => 'money']],
        'ctc' => ['CTC', 'field.salary', ['Code' => '', 'Name' => '', 'Department' => '', 'Designation' => '', 'Annual CTC' => 'money', 'Monthly gross' => 'money', 'Effective from' => 'date']],
        'employee_cost' => ['Employee cost by branch and department', 'field.payroll_reports', ['Month' => '', 'Branch' => '', 'Department' => '', 'Employees' => 'int', 'Cost' => 'money']],
        'expenses' => ['Expenses', 'expenses.view', ['Claim date' => 'date', 'Code' => '', 'Name' => '', 'Claim' => '', 'Amount' => 'money', 'Status' => '', 'Payment' => '']],
        'loan_outstanding' => ['Loan outstanding', 'loans.view', ['Code' => '', 'Name' => '', 'Loan type' => '', 'Amount' => 'money', 'Outstanding' => 'money', 'Status' => '']],
        'kpi_monthly' => ['KPI monthly ratings', 'kpi.view', ['Name' => '', 'E-mail' => '', 'Department' => '', 'Branch' => '', 'Designation' => '', 'Month' => '', 'Score' => 'num', 'Rating' => 'num', 'Parameters' => '']],
        'kpi_parameters' => ['KPI parameter achievement', 'kpi.view', ['Month' => '', 'Name' => '', 'Parameter' => '', 'Target' => '', 'Weightage' => 'num', 'Achieved' => 'num', 'Achievement %' => 'num', 'Score' => 'num']],
        'incentives' => ['Incentives', 'incentives.view', ['Month' => '', 'Code' => '', 'Name' => '', 'Scheme' => '', 'Eligible value' => 'money', 'Achievement %' => 'num', 'Payable' => 'money', 'Paid' => 'money', 'Status' => '']],
        'appraisals' => ['Appraisals', 'appraisal.view', ['Cycle' => '', 'Code' => '', 'Name' => '', 'KPI rating' => 'num', 'Final score' => 'num', 'Stage' => '', 'Status' => '']],
        'recruitment' => ['Recruitment', 'recruitment.view', ['Vacancy' => '', 'Branch' => '', 'Opened' => 'date', 'Positions' => 'int', 'Filled' => 'int', 'Applications' => 'int', 'Days open' => 'int', 'Cost' => 'money', 'Status' => '']],
        'manpower_budget' => ['Manpower budget v actual', 'planning.view', ['Year' => '', 'Branch' => '', 'Department' => '', 'Approved' => 'int', 'Actual' => 'int', 'Vacant' => 'int', 'CTC budget' => 'money', 'Actual CTC' => 'money', 'Variance' => 'money']],
        'productivity' => ['Revenue per employee', 'planning.view', ['Month' => '', 'Branch' => '', 'Revenue' => 'money', 'Employees' => 'int', 'Revenue per employee' => 'money', 'Employee cost' => 'money', 'Cost % of revenue' => 'num']],
        'training' => ['Training', 'training.view', ['Training' => '', 'Date' => 'date', 'Code' => '', 'Name' => '', 'Attended' => 'bool', 'Assessment' => 'num', 'Effectiveness' => 'num']],
        'skill_matrix' => ['Skill matrix and gaps', 'training.view', ['Code' => '', 'Name' => '', 'Skill' => '', 'Manufacturer' => '', 'Equipment' => '', 'Level' => 'int', 'Required' => 'int', 'Gap' => 'int']],
        'assets' => ['Asset allocation', 'assets.view', ['Asset' => '', 'Name' => '', 'Category' => '', 'Serial number' => '', 'Assigned to' => '', 'Since' => 'date', 'Condition' => '', 'Status' => '']],
        'attrition' => ['Attrition', 'employees.view', ['Code' => '', 'Name' => '', 'Branch' => '', 'Department' => '', 'Joined' => 'date', 'Left' => 'date', 'Status' => '', 'Reason' => '']],
        'exit_settlements' => ['Exit settlements', 'field.salary', ['Code' => '', 'Name' => '', 'Date' => 'date', 'Earnings' => 'money', 'Deductions' => 'money', 'Net' => 'money', 'Status' => '']],
        'approvals_pending' => ['Pending approvals', 'analytics.view', ['Request' => '', 'Raised by' => '', 'Waiting for' => '', 'Step' => '', 'Since' => 'date', 'Due' => 'date']],
        'escalations' => ['Escalations', 'analytics.view', ['Request' => '', 'Raised by' => '', 'Waiting for' => '', 'Escalated' => 'date', 'Status' => '']],
        'compliance' => ['Compliance filings', 'compliance.view', ['Item' => '', 'State' => '', 'Period' => '', 'Due' => 'date', 'Filed' => 'date', 'Challan' => '', 'Status' => '']],
        'audit' => ['Audit log', 'audit.view', ['When' => 'datetime', 'User' => '', 'Action' => '', 'Module' => '', 'Record' => 'int', 'IP address' => '']],
    ];

    public function __construct(private DataScope $scope) {}

    public function catalogue(User $user): array
    {
        return collect(self::REPORTS)->filter(fn ($r) => $this->permitted($user, $r[1]))->map(fn ($r, $k) => ['key' => $k, 'title' => $r[0]])->values()->all();
    }

    public function allowed(User $user, string $key): bool
    {
        return isset(self::REPORTS[$key]) && $this->permitted($user, self::REPORTS[$key][1]);
    }

    private function permitted(User $user, string $permission): bool
    {
        return $user->allows($permission) && ($user->allows('analytics.view') || $user->allows('analytics.export'));
    }

    /** @return array{title: string, columns: array<string, string>, query: Builder} */
    public function build(User $user, string $key, array $f): array
    {
        abort_unless($this->allowed($user, $key), 403);
        $month = preg_match('/^\d{4}-\d{2}$/', $f['month'] ?? '') ? $f['month'] : Clock::month();
        $from = $f['from'] ?? null ?: "$month-01";
        $to = $f['to'] ?? null ?: date('Y-m-t', strtotime("$month-01"));
        $status = $f['status'] ?? null;
        $visible = $this->scope->employees($user);
        foreach (['company_id', 'branch_id', 'department_id'] as $u) {
            ($f[$u] ?? null) && $visible->where($u, $f[$u]);
        }
        ($f['employee_id'] ?? null) && $visible->where('employees.id', $f['employee_id']);
        $ids = $visible->select('employees.id')->toBase();
        $name = "trim(concat(e.first_name, ' ', coalesce(e.last_name, '')))";
        $on = fn (string $table, string $fk = 't.employee_id') => DB::table("$table as t")->join('employees as e', 'e.id', '=', $fk)->leftJoin('branches as b', 'b.id', '=', 'e.branch_id')->leftJoin('departments as d', 'd.id', '=', 'e.department_id')->leftJoin('designations as g', 'g.id', '=', 'e.designation_id')->whereIn('e.id', $ids);
        $people = fn () => DB::table('employees as e')->leftJoin('branches as b', 'b.id', '=', 'e.branch_id')->leftJoin('departments as d', 'd.id', '=', 'e.department_id')->leftJoin('designations as g', 'g.id', '=', 'e.designation_id')->whereIn('e.id', $ids);
        $working = "e.status in ('active','probation','confirmed','notice_period')";
        $slips = fn () => $on('payslips')->join('payroll_periods as p', 'p.id', '=', 't.payroll_period_id')->where('p.month', $month);
        $sum = fn (string $code) => "sum(case when l.component_code = '$code' then l.amount else 0 end)";
        $previous = date('Y-m', strtotime("$month-01 -1 month"));

        $query = match ($key) {
            'employee_master' => $people()->when($status, fn ($q) => $q->where('e.status', $status))->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, b.name as b, d.name as d, g.name as g, e.joining_date, e.status, e.phone, e.work_email"),
            'branch_strength' => $people()->groupBy('b.name')->orderBy('b.name')->selectRaw("b.name as b, sum($working), sum(e.status = 'notice_period'), sum($working and e.employment_category = 'office'), sum($working and e.employment_category in ('sales','field_service','customer_site'))"),
            'department_strength' => $people()->groupBy('d.name', 'b.name')->orderBy('d.name')->selectRaw("d.name as d, b.name as b, sum($working), sum(e.status = 'notice_period')"),
            'attendance_daily' => $on('attendance_days')->whereBetween('t.work_date', [$from, $to])->when($status, fn ($q) => $q->where('t.status', $status))->orderBy('t.work_date')->orderBy('e.employee_code')->selectRaw("t.work_date, e.employee_code, $name, b.name as b, t.status, t.first_in, t.last_out, t.worked_minutes, t.late_minutes"),
            'attendance_monthly' => $on('attendance_days')->whereBetween('t.work_date', ["$month-01", date('Y-m-t', strtotime("$month-01"))])->groupBy('e.id', 'e.employee_code', 'e.first_name', 'e.last_name', 'd.name')->orderBy('e.employee_code')
                ->selectRaw("e.employee_code, $name, d.name as d, sum(t.status in ('present','outdoor_duty','wfh')), sum(t.status = 'half_day'), sum(t.status = 'leave'), sum(t.status in ('absent','missing_punch')), sum(t.status in ('weekly_off','holiday')), sum(t.payable_fraction)"),
            'late_attendance' => $on('attendance_days')->whereBetween('t.work_date', [$from, $to])->where('t.late_minutes', '>', 0)->orderBy('t.work_date')->selectRaw("t.work_date, e.employee_code, $name, d.name as d, t.first_in, t.late_minutes"),
            'missing_punch' => $on('attendance_days')->whereBetween('t.work_date', [$from, $to])->where('t.status', 'missing_punch')->orderBy('t.work_date')->selectRaw("t.work_date, e.employee_code, $name, d.name as d, t.first_in"),
            'overtime' => $on('attendance_days')->whereBetween('t.work_date', [$from, $to])->where('t.overtime_minutes', '>', 0)->groupBy('e.id', 'e.employee_code', 'e.first_name', 'e.last_name', 'd.name')->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, d.name as d, count(*), sum(t.overtime_minutes)"),
            'leave_balance' => $on('leave_balances')->join('leave_types as lt', 'lt.id', '=', 't.leave_type_id')->where('t.year', Clock::financialYear("$month-01"))->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, lt.name as lt, t.year, t.balance, t.pending"),
            'leave_utilization' => $on('leave_requests')->join('leave_types as lt', 'lt.id', '=', 't.leave_type_id')->where('t.status', 'approved')->whereBetween('t.from_date', [$from, $to])->groupBy('e.id', 'e.employee_code', 'e.first_name', 'e.last_name', 'd.name', 'lt.name')->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, d.name as d, lt.name as lt, count(*), sum(t.days)"),
            'payroll_register' => $slips()->orderBy('e.employee_code')->selectRaw("p.month, e.employee_code, $name, b.name as b, t.payable_days, t.gross_earnings, t.total_deductions, t.net_pay, t.employer_cost"),
            'payroll_components' => $slips()->join('payslip_lines as l', 'l.payslip_id', '=', 't.id')->groupBy('p.month', 'l.name', 'l.type')->orderBy('l.type')->orderBy('l.name')->selectRaw('p.month, l.name as ln, l.type, count(*), sum(l.amount)'),
            'statutory_register' => $slips()->join('payslip_lines as l', 'l.payslip_id', '=', 't.id')->groupBy('p.month', 'e.id', 'e.employee_code', 'e.first_name', 'e.last_name')->orderBy('e.employee_code')->selectRaw("p.month, e.employee_code, $name, {$sum('PF')}, {$sum('PF_ER')}, {$sum('EPS_ER')}, {$sum('ESIC')}, {$sum('ESIC_ER')}, {$sum('PT')}, {$sum('TDS')}, {$sum('LWF')}"),
            'salary_comparison' => $slips()->leftJoin('payslips as o', fn ($j) => $j->on('o.employee_id', '=', 't.employee_id')->whereIn('o.payroll_period_id', DB::table('payroll_periods')->where('month', $previous)->select('id')))->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, coalesce(o.net_pay, 0), t.net_pay, t.net_pay - coalesce(o.net_pay, 0)"),
            'ctc' => $on('employee_salaries')->whereNull('t.effective_to')->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, d.name as d, g.name as g, t.annual_ctc, t.monthly_gross, t.effective_from"),
            'employee_cost' => $slips()->groupBy('p.month', 'b.name', 'd.name')->orderBy('b.name')->selectRaw('p.month, b.name as b, d.name as d, count(*), sum(t.ctc_month)'),
            'expenses' => $on('expense_claims')->whereBetween('t.claim_date', [$from, $to])->when($status, fn ($q) => $q->where('t.status', $status))->orderBy('t.claim_date')->selectRaw("t.claim_date, e.employee_code, $name, t.title, t.total_amount, t.status, t.payment_status"),
            'loan_outstanding' => $on('loans')->join('loan_types as lt', 'lt.id', '=', 't.loan_type_id')->where('t.outstanding', '>', 0)->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, lt.name as lt, t.amount, t.outstanding, t.status"),
            // Same columns and meaning as the monthly report in the old KPI software, plus the score.
            'kpi_monthly' => $on('kpi_sheets')->leftJoin('kpi_sheet_lines as l', 'l.kpi_sheet_id', '=', 't.id')->leftJoin('kpi_parameters as k', 'k.id', '=', 'l.kpi_parameter_id')->where('t.month', $month)->groupBy('e.id', 'e.first_name', 'e.last_name', 'e.work_email', 'd.name', 'b.name', 'g.name', 't.month')->orderBy('e.first_name')
                ->selectRaw("$name, e.work_email, d.name as d, b.name as b, g.name as g, t.month, round(avg(t.total_score), 2), round(avg(t.rating), 2), group_concat(distinct k.name order by l.sequence separator ', ')"),
            'kpi_parameters' => $on('kpi_sheets')->join('kpi_sheet_lines as l', 'l.kpi_sheet_id', '=', 't.id')->join('kpi_parameters as k', 'k.id', '=', 'l.kpi_parameter_id')->where('t.month', $month)->orderBy('e.first_name')->orderBy('l.sequence')->selectRaw("t.month, $name, k.name as k, l.target, l.weightage, l.achieved_value, l.achievement_percent, l.score"),
            'incentives' => $on('incentive_payouts')->join('incentive_schemes as s', 's.id', '=', 't.incentive_scheme_id')->where('t.month', $month)->orderBy('e.employee_code')->selectRaw("t.month, e.employee_code, $name, s.name as s, t.eligible_value, t.achievement_percent, t.payable_amount, t.paid_amount, t.status"),
            'appraisals' => $on('appraisals')->join('appraisal_cycles as c', 'c.id', '=', 't.appraisal_cycle_id')->orderByDesc('c.id')->orderBy('e.employee_code')->selectRaw("c.name as c, e.employee_code, $name, t.kpi_average_rating, t.final_score, t.stage, t.status"),
            'recruitment' => DB::table('vacancies as v')->join('branches as b', 'b.id', '=', 'v.branch_id')->when($this->scope->branchIds($user), fn ($q, $i) => $q->whereIn('b.id', $i))->orderByDesc('v.opened_on')->selectRaw('v.title, b.name as b, v.opened_on, v.positions, v.filled, (select count(*) from job_applications a where a.vacancy_id = v.id), datediff(coalesce(v.closed_on, curdate()), v.opened_on), v.recruitment_cost, v.status'),
            'manpower_budget' => DB::table('manpower_budgets as m'),
            'productivity' => DB::table('revenue_figures as r')->leftJoin('branches as b', 'b.id', '=', 'r.branch_id')->where('r.month', 'like', substr($month, 0, 4).'%')->when($this->scope->branchIds($user), fn ($q, $i) => $q->whereIn('b.id', $i))->orderBy('r.month'),
            'training' => $on('training_nominations')->join('training_sessions as s', 's.id', '=', 't.training_session_id')->join('trainings as tr', 'tr.id', '=', 's.training_id')->orderByDesc('s.starts_at')->selectRaw("tr.title, date(s.starts_at), e.employee_code, $name, t.attended, t.assessment_score, t.effectiveness_score"),
            'skill_matrix' => $on('employee_skills')->join('skills as s', 's.id', '=', 't.skill_id')->orderBy('e.employee_code')->selectRaw("e.employee_code, $name, s.name as s, s.manufacturer, s.equipment_category, t.level, t.required_level, greatest(coalesce(t.required_level, 0) - t.level, 0)"),
            'assets' => DB::table('assets as a')->join('asset_categories as c', 'c.id', '=', 'a.asset_category_id')->leftJoin('asset_assignments as t', fn ($j) => $j->on('t.asset_id', '=', 'a.id')->whereNull('t.returned_on'))->leftJoin('employees as e', 'e.id', '=', 't.employee_id')->when($this->scope->branchIds($user), fn ($q, $i) => $q->whereIn('a.branch_id', $i))->orderBy('a.asset_code')->selectRaw("a.asset_code, a.name as an, c.name as c, a.serial_number, $name, t.assigned_on, a.condition, a.status"),
            'attrition' => $people()->whereIn('e.status', ['resigned', 'terminated', 'retired', 'notice_period'])->leftJoin('resignations as r', fn ($j) => $j->on('r.employee_id', '=', 'e.id')->where('r.status', 'approved'))->orderByDesc('e.last_working_day')->selectRaw("e.employee_code, $name, b.name as b, d.name as d, e.joining_date, e.last_working_day, e.status, r.reason"),
            'exit_settlements' => $on('settlements')->orderByDesc('t.settlement_date')->selectRaw("e.employee_code, $name, t.settlement_date, t.total_earnings, t.total_deductions, t.net_payable, t.status"),
            'approvals_pending', 'escalations' => DB::table('workflow_tasks as t')->join('workflow_instances as i', 'i.id', '=', 't.workflow_instance_id')->join('workflow_steps as s', 's.id', '=', 't.workflow_step_id')->join('users as u', 'u.id', '=', 't.assignee_id')->join('users as r', 'r.id', '=', 'i.initiator_id')->where('t.status', 'pending')
                ->where(fn ($q) => $q->whereIn('i.employee_id', $ids)->orWhere('t.assignee_id', $user->id))->when($key === 'escalations', fn ($q) => $q->whereNotNull('t.escalated_at'))->orderBy('t.due_at')
                ->selectRaw($key === 'escalations' ? 'i.title, r.name as r, u.name as u, date(t.escalated_at), i.status' : 'i.title, r.name as r, u.name as u, s.name as s, date(t.created_at), date(t.due_at)'),
            'compliance' => DB::table('compliance_filings as f')->join('compliance_items as c', 'c.id', '=', 'f.compliance_item_id')->when($status, fn ($q) => $q->where('f.status', $status))->orderBy('f.due_date')->selectRaw('c.name as c, c.state, f.period, f.due_date, f.filed_on, f.challan_number, f.status'),
            'audit' => DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->whereBetween('a.created_at', [$from, "$to 23:59:59"])->orderByDesc('a.id')->selectRaw('a.created_at, u.name as u, a.action, a.module, a.record_id, a.ip_address'),
        };
        if ($key === 'manpower_budget') {
            $actual = "(select count(*) from employees e where e.branch_id = m.branch_id and e.department_id = m.department_id and (m.designation_id is null or e.designation_id = m.designation_id) and $working)";
            $cost = "(select coalesce(sum(s.annual_ctc), 0) from employee_salaries s join employees e on e.id = s.employee_id where s.effective_to is null and e.branch_id = m.branch_id and e.department_id = m.department_id and (m.designation_id is null or e.designation_id = m.designation_id) and $working)";
            $query = DB::table('manpower_budgets as m')->join('branches as b', 'b.id', '=', 'm.branch_id')->join('departments as d', 'd.id', '=', 'm.department_id')->when($this->scope->branchIds($user), fn ($q, $i) => $q->whereIn('b.id', $i))->orderBy('m.financial_year')->orderBy('b.name')
                ->selectRaw("m.financial_year, b.name as b, d.name as d, m.approved_headcount, $actual, greatest(m.approved_headcount - $actual, 0), m.annual_ctc_budget, $cost, m.annual_ctc_budget - $cost");
        }
        if ($key === 'productivity') {
            $count = "(select count(*) from employees e where (r.branch_id is null or e.branch_id = r.branch_id) and $working)";
            $cost = '(select coalesce(sum(s.ctc_month), 0) from payslips s join payroll_periods p on p.id = s.payroll_period_id where p.month = r.month and (r.branch_id is null or s.branch_id = r.branch_id))';
            $query->selectRaw("r.month, b.name as b, r.revenue, $count, round(r.revenue / nullif($count, 0), 2), $cost, round($cost * 100 / nullif(r.revenue, 0), 2)");
        }

        return ['title' => self::REPORTS[$key][0], 'columns' => self::REPORTS[$key][2], 'query' => $query];
    }

    /** @return list<list<mixed>> */
    public function rows(array $report, ?int $limit = null): array
    {
        $formats = array_values($report['columns']);

        return ($limit ? $report['query']->limit($limit) : $report['query'])->get()->map(fn ($row) => array_map(fn ($v, $i) => $this->format($v, $formats[$i] ?? ''), array_values((array) $row), array_keys(array_values((array) $row))))->all();
    }

    private function format(mixed $value, string $format): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($format) {
            'date' => date('d/m/Y', strtotime($value)), 'time' => Clock::local($value)->format('H:i'), 'datetime' => Clock::local($value)->format('d/m/Y H:i'),
            'int' => (int) $value, 'bool' => $value ? 'Yes' : 'No', '' => is_string($value) && preg_match('/^[a-z]+(_[a-z]+)+$/', $value) ? ucfirst(str_replace('_', ' ', $value)) : $value,
            default => (string) $value,
        };
    }
}
