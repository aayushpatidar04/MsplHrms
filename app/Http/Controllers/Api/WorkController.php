<?php

namespace App\Http\Controllers\Api;

use App\Domain\Attendance\AttendanceService;
use App\Domain\Kpi\KpiService;
use App\Domain\Resources\ResourceService;
use App\Domain\Security\DataScope;
use App\Domain\Workflow\WorkflowEngine;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\KpiController;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\ExpenseClaim;
use App\Models\HrmsNotification;
use App\Models\KpiSheet;
use App\Models\LeaveBalance;
use App\Models\Payslip;
use App\Models\WorkflowTask;
use App\Support\Clock;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class WorkController extends ApiController
{
    public function punch(Request $request, AttendanceService $service, string $direction): JsonResponse
    {
        abort_unless($request->user()->employee !== null, 403);
        $type = ['check-in' => 'in', 'check-out' => 'out', 'break-start' => 'break_out', 'break-end' => 'break_in'][$direction];
        $request->merge(['type' => $type, 'source' => $request->input('source', 'mobile')]);
        $data = $request->validate(AttendanceController::PUNCH);
        if ($request->hasFile('selfie')) {
            $data['selfie_path'] = $request->file('selfie')->store('selfies', 'local');
        }
        unset($data['selfie']);
        $punch = $service->punch($request->user()->employee, $data);

        return $this->ok(['punch' => $punch->only(['uuid', 'punch_type', 'punched_at', 'geofence_status', 'matched_site', 'sync_status', 'verification_status'])], 201);
    }

    public function attendance(Request $request): JsonResponse
    {
        $e = $request->user()->employee ?? abort(403);
        $month = KpiController::month($request);

        return $this->ok(['month' => $month, 'days' => AttendanceDay::query()->where('employee_id', $e->id)->whereBetween('work_date', ["$month-01", CarbonImmutable::parse("$month-01")->endOfMonth()->toDateString()])->orderByDesc('work_date')->get(),
            'punches' => AttendancePunch::query()->where('employee_id', $e->id)->where('punched_at', '>=', now()->subHours(20))->orderBy('punched_at')->get(['uuid', 'punch_type', 'punched_at', 'geofence_status', 'matched_site', 'verification_status'])]);
    }

    public function leaveBalance(Request $request): JsonResponse
    {
        $e = $request->user()->employee ?? abort(403);

        return $this->ok(LeaveBalance::query()->with('leaveType:id,name,code,allow_half_day')->where('employee_id', $e->id)->where('year', Clock::financialYear(Clock::today()))->get()->map(fn ($b) => ['leave_type_id' => $b->leave_type_id, 'name' => $b->leaveType->name, 'code' => $b->leaveType->code, 'allow_half_day' => $b->leaveType->allow_half_day, 'balance' => $b->balance, 'pending' => $b->pending]));
    }

    /** Create and submit in one step, as the mobile form does. */
    public function request(Request $request, ResourceService $service, string $resource): JsonResponse
    {
        [$record, $instance] = DB::transaction(function () use ($request, $service, $resource) {
            $record = $service->save($request->user(), $resource, $request->all());

            return [$record, $service->submit($request->user(), $resource, $record)];
        });

        return $this->ok(['id' => $record->id, 'status' => $record->refresh()->status, 'workflow_id' => $instance->id], 201);
    }

    public function approvals(Request $request, WorkflowEngine $engine): JsonResponse
    {
        return $this->ok(ApprovalController::pending($request->user(), $request->query('type'))->paginate(min(50, $request->integer('per_page', 20)))->through(fn ($t) => ApprovalController::present($t, $engine)));
    }

    public function decide(Request $request, WorkflowEngine $engine, WorkflowTask $task, string $action): JsonResponse
    {
        $instance = $engine->act($task, $request->user(), $action, $request->validate(['comments' => 'nullable|string|max:2000'])['comments'] ?? null);

        return $this->ok(['status' => $instance->status, 'version' => $instance->record_version]);
    }

    public function notifications(Request $request): JsonResponse
    {
        return $this->ok(HrmsNotification::query()->where('user_id', $request->user()->id)->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))->latest('id')->paginate(min(50, $request->integer('per_page', 25))), meta: ['unread' => HrmsNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->count()]);
    }

    public function read(Request $request, ?int $id = null): JsonResponse
    {
        HrmsNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->when($id, fn ($q) => $q->whereKey($id))->update(['read_at' => now()]);

        return $this->ok();
    }

    public function payslips(Request $request): JsonResponse
    {
        return $this->ok(Payslip::query()->with('payrollPeriod:id,month,pay_date')->where('employee_id', $request->user()->employee_id ?? 0)->where('status', 'published')->latest('id')->paginate(12)
            ->through(fn ($s) => $s->only(['id', 'payable_days', 'gross_earnings', 'total_deductions', 'net_pay']) + ['month' => $s->payrollPeriod->month]));
    }

    public function payslip(Request $request, int $id): JsonResponse|Response
    {
        $slip = Payslip::query()->with(['payrollPeriod', 'employee.company'])->where('employee_id', $request->user()->employee_id ?? 0)->where('status', 'published')->findOrFail($id);
        $lines = $slip->lines()->orderBy('sequence')->get();

        return $request->query('format') === 'pdf' ? Pdf::loadView('pdf.payslip', compact('slip', 'lines'))->setPaper('a4')->download("payslip-{$slip->payrollPeriod->month}.pdf")
            : $this->ok($slip->only(['id', 'days_in_month', 'payable_days', 'lop_days', 'gross_earnings', 'total_deductions', 'net_pay']) + ['month' => $slip->payrollPeriod->month, 'lines' => $lines->map->only(['name', 'type', 'amount'])]);
    }

    public function kpi(Request $request): JsonResponse
    {
        $e = $request->user()->employee ?? abort(403);
        $month = KpiController::month($request);

        return $this->ok(['month' => $month, 'sheets' => KpiSheet::query()->where(['employee_id' => $e->id, 'month' => $month])->get()->map(KpiController::present(...)),
            'history' => DB::table('kpi_sheets')->where('employee_id', $e->id)->where('month', '<=', Clock::month())->groupBy('month')->orderByDesc('month')->limit(12)->selectRaw('month, round(avg(total_score), 2) score, round(avg(rating), 2) rating')->get()]);
    }

    public function kpiEntries(Request $request, KpiService $kpi): JsonResponse
    {
        $e = $request->user()->employee ?? abort(403);
        $d = $request->validate(['date' => 'required|date_format:Y-m-d', 'entries' => 'required|array', 'entries.*.value' => 'nullable|string|max:250', 'entries.*.link' => 'nullable|url:https|max:500', 'entries.*.files' => 'nullable|array|max:5', 'entries.*.files.*' => 'file|max:'.config('hrms.max_upload_kb').'|mimes:'.config('hrms.upload_mimes')]);

        return $this->ok(['saved' => $kpi->submitEntries($e, $d['date'], KpiController::withProof($request, $d['entries']))], 201);
    }

    public function kpiReview(Request $request, DataScope $scope): JsonResponse
    {
        abort_unless($request->user()->allows('kpi.approve'), 403);
        $ids = $scope->employees($request->user())->where('employees.id', '!=', $request->user()->employee_id ?? 0)->select('employees.id');

        return $this->ok(KpiController::pendingQuery($ids)->orderBy('entry_date')->paginate(50)->through(KpiController::presentEntry(...)));
    }

    public function kpiDecide(Request $request, DataScope $scope, KpiService $kpi): JsonResponse
    {
        abort_unless($request->user()->allows('kpi.approve'), 403);
        $d = $request->validate(['ids' => 'required|array|max:100', 'ids.*' => 'integer', 'approve' => 'required|boolean', 'note' => 'nullable|string|max:1000']);
        $people = $scope->employees($request->user())->where('employees.id', '!=', $request->user()->employee_id ?? 0)->select('employees.id');
        $ids = KpiController::pendingQuery($people)->whereIn('id', $d['ids'])->pluck('id')->all();
        abort_if($ids === [], 403);

        return $this->ok(['decided' => $kpi->review($request->user(), $ids, $d['approve'], $d['note'] ?? null)]);
    }

    /** Whole claim in one call: header, items and receipts, then submitted. client_uuid makes offline retries safe. */
    public function expense(Request $request, ResourceService $service): JsonResponse
    {
        $e = $request->user()->employee ?? abort(403);
        $d = $request->validate(['client_uuid' => 'required|uuid', 'title' => 'required|string|max:255', 'project_code' => 'nullable|string|max:50', 'items' => 'required|array|min:1|max:30', 'items.*' => 'array', 'items.*.receipt_path' => 'nullable|file|max:'.config('hrms.max_upload_kb').'|mimes:'.config('hrms.upload_mimes'), 'submit' => 'boolean']);
        if ($existing = ExpenseClaim::query()->where(['employee_id' => $e->id, 'client_uuid' => $d['client_uuid']])->first()) {
            return $this->ok(['id' => $existing->id, 'status' => $existing->status, 'total_amount' => $existing->total_amount]);
        }
        $claim = DB::transaction(function () use ($request, $service, $d) {
            $claim = $service->save($request->user(), 'expense_claims', ['title' => $d['title'], 'project_code' => $d['project_code'] ?? null, 'claim_date' => Clock::today()]);
            $claim->forceFill(['client_uuid' => $d['client_uuid']])->save();
            foreach ($d['items'] as $i => $item) {
                $service->save($request->user(), 'expense_items', ['expense_claim_id' => $claim->id] + $request->input("items.$i", []) + array_filter(['receipt_path' => $request->file("items.$i.receipt_path")]));
            }
            $request->boolean('submit', true) && $service->submit($request->user(), 'expense_claims', $claim->refresh());

            return $claim->refresh();
        });

        return $this->ok($claim->only(['id', 'status', 'total_amount']), 201);
    }

    public function teamAttendance(Request $request, DataScope $scope): JsonResponse
    {
        abort_unless($request->user()->allows('attendance.view'), 403);
        $date = $request->validate(['date' => 'nullable|date_format:Y-m-d'])['date'] ?? Clock::today();
        $days = AttendanceDay::query()->where('work_date', $date)->whereIn('employee_id', $scope->employees($request->user())->select('employees.id'))->get()->keyBy('employee_id');

        return $this->ok($scope->employees($request->user())->working()->with(['branch:id,name', 'department:id,name'])->orderBy('first_name')->get()->map(fn ($e) => ['id' => $e->id, 'name' => $e->full_name, 'branch' => $e->branch?->name, 'department' => $e->department?->name, 'status' => $days[$e->id]->status ?? 'not_in', 'first_in' => $days[$e->id]->first_in ?? null, 'last_out' => $days[$e->id]->last_out ?? null, 'late_minutes' => $days[$e->id]->late_minutes ?? 0]), meta: ['date' => $date]);
    }

    public function teamPerformance(Request $request, DataScope $scope): JsonResponse
    {
        abort_unless($request->user()->allows('kpi.view'), 403);
        $month = KpiController::month($request);

        return $this->ok(DB::table('kpi_sheets as s')->join('employees as e', 'e.id', '=', 's.employee_id')->join('departments as d', 'd.id', '=', 'e.department_id')->where('s.month', $month)->whereIn('e.id', $scope->employees($request->user())->select('employees.id')->toBase())
            ->groupBy('e.id', 'e.first_name', 'e.last_name', 'd.name')->orderByDesc('rating')->selectRaw("e.id, trim(concat(e.first_name, ' ', coalesce(e.last_name, ''))) name, d.name department, round(avg(s.total_score), 2) score, round(avg(s.rating), 2) rating")->get(), meta: ['month' => $month]);
    }
}
