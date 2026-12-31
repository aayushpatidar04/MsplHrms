<?php

namespace App\Http\Controllers;

use App\Domain\Attendance\AttendanceService;
use App\Domain\Security\DataScope;
use App\Models\AttendanceDay;
use App\Models\AttendancePeriod;
use App\Models\AttendancePunch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public const PUNCH = ['type' => 'required|in:in,out,break_out,break_in', 'source' => 'required|in:web,mobile,customer_site,wfh', 'uuid' => 'required|uuid', 'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180', 'accuracy' => 'nullable|numeric|min:0',
        'device_uuid' => 'nullable|string|max:100', 'device_time' => 'nullable|date', 'offline' => 'boolean', 'remarks' => 'nullable|string|max:255', 'selfie' => 'nullable|image|max:5120'];

    public function index(Request $request): Response
    {
        $e = $request->user()->employee;
        abort_unless($e !== null, 403, 'Your login is not linked to an employee.');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : Clock::month();
        $end = CarbonImmutable::parse("$month-01")->endOfMonth()->toDateString();

        return Inertia::render('attendance/Mine', [
            'month' => $month,
            'days' => fn () => AttendanceDay::query()->where('employee_id', $e->id)->whereBetween('work_date', ["$month-01", $end])->orderBy('work_date')->get(),
            'punches' => fn () => AttendancePunch::query()->where('employee_id', $e->id)->where('punched_at', '>=', now()->subHours(20))->orderBy('punched_at')->get(['id', 'punch_type', 'punched_at', 'source', 'geofence_status', 'matched_site', 'verification_status']),
            'holidays' => Holiday::query()->where('company_id', $e->company_id)->whereBetween('holiday_date', ["$month-01", $end])->where(fn ($q) => $q->whereNull('state')->orWhere('state', $e->branch->state))->get(['name', 'holiday_date']),
            'shift' => app(AttendanceService::class)->shiftFor($e, Clock::today())->only(['name', 'start_time', 'end_time', 'grace_in_minutes']),
        ]);
    }

    public function punch(Request $request, AttendanceService $service): RedirectResponse
    {
        abort_unless($request->user()->employee !== null, 403);
        $service->punch($request->user()->employee, ['source' => $request->input('source', 'web'), 'offline' => false] + $request->validate(['source' => 'nullable|in:web,wfh'] + array_diff_key(self::PUNCH, ['source' => 1, 'selfie' => 1])));

        return back()->with('success', 'Attendance recorded.');
    }

    public function live(Request $request, DataScope $scope): Response
    {
        abort_unless($request->user()->allows('attendance.view'), 403);
        $date = $request->query('date') ?: Clock::today();
        $unit = $request->session()->get('unit', []);

        return Inertia::render('attendance/Live', ['date' => $date, 'rows' => function () use ($request, $scope, $date, $unit) {
            $people = $scope->employees($request->user())->working()->with(['branch:id,name', 'department:id,name', 'designation:id,name'])->when($unit['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))->when($unit['department_id'] ?? null, fn ($q, $d) => $q->where('department_id', $d))->orderBy('first_name')->get();
            $days = AttendanceDay::query()->where('work_date', $date)->whereIn('employee_id', $people->modelKeys())->get()->keyBy('employee_id');
            $last = AttendancePunch::query()->whereIn('id', AttendancePunch::query()->whereIn('employee_id', $people->modelKeys())->where('punched_at', '>=', CarbonImmutable::parse($date, Clock::tz())->utc())->where('punched_at', '<', CarbonImmutable::parse($date, Clock::tz())->addDay()->utc())->groupBy('employee_id')->selectRaw('max(id)'))->get()->keyBy('employee_id');

            return $people->map(fn (Employee $e) => ['id' => $e->id, 'name' => $e->full_name, 'code' => $e->employee_code, 'branch' => $e->branch?->name, 'department' => $e->department?->name, 'category' => $e->employment_category, 'status' => $days[$e->id]->status ?? 'not_in',
                'first_in' => $days[$e->id]->first_in ?? null, 'last_out' => $days[$e->id]->last_out ?? null, 'late' => $days[$e->id]->late_minutes ?? 0, 'place' => $last[$e->id]->matched_site ?? null, 'geofence' => $last[$e->id]->geofence_status ?? null, 'source' => $last[$e->id]->source ?? null]);
        }]);
    }

    public function register(Request $request, DataScope $scope): Response
    {
        abort_unless($request->user()->allows('attendance.view'), 403);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : Clock::month();
        $unit = $request->session()->get('unit', []);
        $people = $scope->employees($request->user())->working()->when($unit['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))->when($unit['department_id'] ?? null, fn ($q, $d) => $q->where('department_id', $d))->orderBy('employee_code')->paginate(40)->withQueryString();
        $days = AttendanceDay::query()->whereIn('employee_id', $people->pluck('id'))->whereBetween('work_date', ["$month-01", CarbonImmutable::parse("$month-01")->endOfMonth()->toDateString()])->get()->groupBy('employee_id');

        return Inertia::render('attendance/Register', ['month' => $month, 'days' => CarbonImmutable::parse("$month-01")->daysInMonth,
            'people' => $people->through(fn ($e) => ['id' => $e->id, 'name' => $e->full_name, 'code' => $e->employee_code, 'days' => ($days[$e->id] ?? collect())->mapWithKeys(fn ($d) => [$d->work_date->day => $d->status]), 'payable' => (string) ($days[$e->id] ?? collect())->sum('payable_fraction')]),
            'companies' => Company::query()->get(['id', 'name'])->map(fn ($c) => $c->toArray() + ['locked' => AttendancePeriod::query()->where(['company_id' => $c->id, 'month' => $month])->whereNotNull('locked_at')->exists()]), 'can' => ['lock' => $request->user()->allows('attendance.lock'), 'unlock' => $request->user()->allows('attendance.unlock')]]);
    }

    public function lock(Request $request, AttendanceService $service, string $action): RedirectResponse
    {
        abort_unless($request->user()->allows("attendance.$action"), 403);
        $d = $request->validate(['company_id' => 'required|exists:companies,id', 'month' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        $action === 'lock' ? $service->lockMonth((int) $d['company_id'], $d['month'], $request->user()->id) : $service->unlockMonth((int) $d['company_id'], $d['month']);

        return back()->with('success', "Attendance {$action}ed.");
    }

    public function leaveCalendar(Request $request, DataScope $scope): Response
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : Clock::month();
        $end = CarbonImmutable::parse("$month-01")->endOfMonth()->toDateString();
        $e = $request->user()->employee;
        $ids = $request->user()->allows('leave.view') ? $scope->employees($request->user())->select('employees.id') : Employee::query()->where('department_id', $e?->department_id)->where('branch_id', $e?->branch_id)->select('id');
        $wide = $request->user()->allows('leave.view');

        return Inertia::render('attendance/LeaveCalendar', ['month' => $month,
            // Colleagues see who is away, not why.
            'leaves' => DB::table('leave_requests as l')->join('employees as e', 'e.id', '=', 'l.employee_id')->join('leave_types as t', 't.id', '=', 'l.leave_type_id')->whereIn('l.employee_id', $ids)->whereIn('l.status', ['approved', 'pending_approval'])->where('l.from_date', '<=', $end)->where('l.to_date', '>=', "$month-01")->orderBy('l.from_date')
                ->get(['l.id', 'l.from_date', 'l.to_date', 'l.status', 'l.is_half_day', DB::raw("trim(concat(e.first_name, ' ', coalesce(e.last_name, ''))) as name"), $wide ? 't.name as type' : DB::raw("'Away' as type")]),
            'holidays' => Holiday::query()->whereBetween('holiday_date', ["$month-01", $end])->get(['name', 'holiday_date', 'state'])]);
    }
}
