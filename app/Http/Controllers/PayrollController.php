<?php

namespace App\Http\Controllers;

use App\Domain\Incentives\IncentiveService;
use App\Domain\Payroll\PayrollService;
use App\Domain\Security\DataScope;
use App\Domain\Workflow\WorkflowEngine;
use App\Exports\ResourceExport;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\EmployeeBankAccount;
use App\Models\IncentiveScheme;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Support\Clock;
use App\Support\Dec;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(private PayrollService $payroll, private DataScope $scope) {}

    public function index(Request $request): Response
    {
        $this->allow($request, 'payroll.view');

        return Inertia::render('payroll/Index', ['periods' => PayrollPeriod::query()->whereIn('company_id', $this->companies($request->user()))->with('company:id,name')->withCount('payslips')->withSum('payslips', 'net_pay')->orderByDesc('month')->paginate(12), 'companies' => Company::query()->whereIn('id', $this->companies($request->user()))->get(['id', 'name']), 'month' => Clock::now()->subMonth()->format('Y-m'), 'can' => ['create' => $request->user()->allows('payroll.create')]]);
    }

    public function open(Request $request): RedirectResponse
    {
        $this->allow($request, 'payroll.create');
        $d = $request->validate(['company_id' => 'required|integer', 'month' => 'required|date_format:Y-m']);
        abort_unless(in_array((int) $d['company_id'], $this->companies($request->user()), true), 403);

        return redirect('/payroll/'.$this->payroll->open((int) $d['company_id'], $d['month'])->id);
    }

    public function show(Request $request, int $id): Response
    {
        $this->allow($request, 'payroll.view');
        $period = $this->period($request, $id);
        $u = $request->user();
        $slips = $period->payslips();

        return Inertia::render('payroll/Show', [
            'period' => $period->load('company:id,name')->toArray() + ['calculated_name' => User::query()->find($period->calculated_by)?->name, 'verified_name' => User::query()->find($period->verified_by)?->name],
            'blockers' => in_array($period->status, ['open', 'calculated', 'returned', 'rejected'], true) ? $this->payroll->blockers($period) : [],
            'totals' => ['employees' => $slips->count(), 'gross' => Dec::round((string) $slips->sum('gross_earnings')), 'deductions' => Dec::round((string) $slips->sum('total_deductions')), 'net' => Dec::round((string) $slips->sum('net_pay')), 'employer' => Dec::round((string) $slips->sum('employer_cost'))],
            'slips' => $period->payslips()->with(['employee', 'department:id,name'])->when($request->query('q'), fn ($q, $s) => $q->whereHas('employee', fn ($e) => $e->where('first_name', 'like', "%$s%")->orWhere('employee_code', 'like', "%$s%")))->orderBy('employee_id')->paginate(25)->withQueryString()
                ->through(fn ($s) => $s->only(['id', 'payable_days', 'lop_days', 'gross_earnings', 'total_deductions', 'net_pay', 'status']) + ['name' => $s->employee->full_name, 'code' => $s->employee->employee_code, 'department' => $s->department->name]),
            'workflow' => WorkflowInstance::query()->with(['tasks.assignee', 'tasks.workflowStep'])->where(['subject_type' => 'payroll_periods', 'subject_id' => $id])->latest('id')->first()?->tasks->whereNotIn('status', ['skipped'])->map(fn ($t) => ['step' => $t->workflowStep->name, 'assignee' => $t->assignee->name, 'status' => $t->status, 'comments' => $t->comments])->values(),
            'can' => ['calculate' => $u->allows('payroll.create'), 'verify' => $u->allows('payroll.verify') && $period->calculated_by !== $u->id, 'submit' => $u->allows('payroll.create') || $u->allows('payroll.verify'), 'publish' => $u->allows('payroll.verify') || $u->allows('payroll.approve'), 'bank' => $u->allows('field.bank') && $u->allows('payroll.export')],
        ]);
    }

    public function action(Request $request, int $id, string $action, WorkflowEngine $engine): RedirectResponse
    {
        $period = $this->period($request, $id);
        $this->allow($request, ['calculate' => 'payroll.create', 'verify' => 'payroll.verify', 'submit' => 'payroll.view', 'publish' => 'payroll.verify'][$action]);
        $message = match ($action) {
            'calculate' => (function () use ($period, $request) {
                set_time_limit(600);
                $r = $this->payroll->calculate($period, $request->user());

                return "{$r['calculated']} payslips calculated.".($r['skipped'] ? ' Not calculated: '.implode('; ', array_slice($r['skipped'], 0, 8)).(count($r['skipped']) > 8 ? ' and '.(count($r['skipped']) - 8).' more' : '') : '');
            })(),
            'verify' => tap('Verified. It can now be sent for approval.', fn () => $this->payroll->verify($period, $request->user())),
            'submit' => tap('Sent for approval.', fn () => $engine->submit($period, 'payroll', $request->user())),
            'publish' => $this->payroll->publish($period).' payslips published.',
        };

        return back()->with('success', $message);
    }

    public function payslips(Request $request): Response
    {
        abort_unless($request->user()->employee_id !== null, 403);

        return Inertia::render('payroll/MyPayslips', ['slips' => Payslip::query()->with('payrollPeriod:id,month,pay_date')->where('employee_id', $request->user()->employee_id)->where('status', 'published')->latest('id')->get()
            ->map(fn ($s) => $s->only(['id', 'payable_days', 'gross_earnings', 'total_deductions', 'net_pay']) + ['month' => $s->payrollPeriod->month])]);
    }

    public function payslip(Request $request, int $id): Response
    {
        $slip = $this->slip($request->user(), $id);

        return Inertia::render('payroll/Payslip', ['slip' => $slip->toArray(), 'month' => $slip->payrollPeriod->month, 'lines' => $slip->lines()->orderBy('sequence')->get()]);
    }

    public function pdf(Request $request, int $id): HttpResponse
    {
        $slip = $this->slip($request->user(), $id);

        return Pdf::loadView('pdf.payslip', ['slip' => $slip->load(['employee.company', 'payrollPeriod']), 'lines' => $slip->lines()->orderBy('sequence')->get()])->setPaper('a4')->download("payslip-{$slip->employee->employee_code}-{$slip->payrollPeriod->month}.pdf");
    }

    /** Generic bank transfer file; bank-specific layouts are a column mapping in PAYROLL_CONFIGURATION.md. */
    public function bankFile(Request $request, int $id): StreamedResponse
    {
        $this->allow($request, 'payroll.export');
        $this->allow($request, 'field.bank');
        $period = $this->period($request, $id);
        abort_unless(in_array($period->status, ['locked', 'paid'], true), 422, 'Payroll is not approved yet.');
        AuditLog::record('bank_file_exported', 'payroll_periods', $id, module: 'payroll');

        return response()->streamDownload(function () use ($period) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee code', 'Beneficiary name', 'Account number', 'IFSC', 'Amount', 'Narration', 'Remark'], escape: '');
            foreach ($period->payslips()->with('employee')->where('net_pay', '>', 0)->get() as $s) {
                $b = EmployeeBankAccount::query()->where('employee_id', $s->employee_id)->where('is_primary', true)->first();
                fputcsv($out, array_map(ResourceExport::safe(...), [$s->employee->employee_code, $b?->account_holder ?? $s->employee->full_name, $b ? "\t".$b->account_number : '', $b?->ifsc ?? '', $s->net_pay, "Salary $period->month", $b ? '' : 'NO BANK ACCOUNT']), escape: '');
            }
            fclose($out);
        }, "bank-transfer-$period->month.csv", ['Content-Type' => 'text/csv']);
    }

    public function incentives(Request $request): Response
    {
        $this->allow($request, 'incentives.view');

        return Inertia::render('payroll/Incentives', ['schemes' => IncentiveScheme::query()->where('is_active', true)->withCount('incentiveSlabs')->get(), 'month' => Clock::now()->subMonth()->format('Y-m'), 'can' => ['run' => $request->user()->allows('incentives.create')]]);
    }

    public function runIncentives(Request $request, IncentiveService $service): RedirectResponse
    {
        $this->allow($request, 'incentives.create');
        $d = $request->validate(['incentive_scheme_id' => 'required|exists:incentive_schemes,id', 'month' => 'required|date_format:Y-m']);
        $count = $service->run(IncentiveScheme::query()->with('incentiveSlabs')->findOrFail($d['incentive_scheme_id']), $d['month']);

        return redirect("/r/incentive_payouts?filter[month]={$d['month']}")->with('success', "$count incentive(s) calculated.");
    }

    private function allow(Request $request, string $permission): void
    {
        abort_unless($request->user()->allows($permission), 403);
        str_starts_with($permission, 'payroll') && abort_unless($request->user()->allows('field.payroll_reports'), 403);
    }

    /** @return list<int> */
    private function companies(User $user): array
    {
        return $this->scope->seesEveryone($user) ? Company::query()->pluck('id')->all() : $user->dataScopes()->where('scope_type', 'company')->pluck('scope_id')->push($user->employee?->company_id)->filter()->unique()->map(fn ($i) => (int) $i)->values()->all();
    }

    private function period(Request $request, int $id): PayrollPeriod
    {
        return PayrollPeriod::query()->whereIn('company_id', $this->companies($request->user()))->findOrFail($id);
    }

    private function slip(User $user, int $id): Payslip
    {
        $slip = Payslip::query()->with('payrollPeriod')->findOrFail($id);
        $own = $slip->employee_id === $user->employee_id && $slip->status === 'published';
        abort_unless($own || ($user->allows('field.payroll_reports') && $user->allows('payroll.view') && $this->scope->canSeeEmployee($user, $slip->employee_id)), 404);
        $own || AuditLog::record('payslip_viewed', 'payslips', $id, module: 'payroll');

        return $slip;
    }
}
