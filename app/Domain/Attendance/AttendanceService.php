<?php

namespace App\Domain\Attendance;

use App\Domain\Notifications\Outbox;
use App\Models\AttendanceDay;
use App\Models\AttendancePeriod;
use App\Models\AttendancePunch;
use App\Models\AttendanceRegularization;
use App\Models\CustomerSite;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OutdoorDuty;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    /** Minutes before shift start / after which a punch still belongs to that work date. */
    private const EARLY_WINDOW = 360;

    private const DAY_WINDOW = 1440;

    public function __construct(private Outbox $outbox) {}

    /**
     * @param  array{uuid: string, type: string, source: string, device_uuid?: ?string, device_time?: ?string, latitude?: mixed, longitude?: mixed, accuracy?: mixed, offline?: bool, selfie_path?: ?string, remarks?: ?string}  $data
     */
    public function punch(Employee $employee, array $data): AttendancePunch
    {
        if (! in_array($employee->status, Employee::WORKING, true)) {
            throw new BusinessRuleException('Attendance is only available to active employees.', 'EMPLOYEE_INACTIVE');
        }
        if ($existing = AttendancePunch::query()->where('uuid', $data['uuid'])->first()) {
            if ($existing->employee_id !== $employee->id) {
                throw new BusinessRuleException('This punch id was already used.', 'PUNCH_ID_USED');
            }

            return $existing;
        }
        $offline = (bool) ($data['offline'] ?? false);
        $trusted = $data['source'] === 'biometric';
        $deviceTime = isset($data['device_time']) ? CarbonImmutable::parse($data['device_time'])->utc() : null;
        if (($offline || $trusted) && ! $deviceTime) {
            throw new BusinessRuleException('Offline punches need the device time.', 'DEVICE_TIME_REQUIRED');
        }
        $at = $offline || $trusted ? $deviceTime : CarbonImmutable::now('UTC');
        if ($offline && ($at->isFuture() || $at->lt(now()->subHours((int) Setting::get('attendance.offline_max_hours', $employee->company_id, $employee->branch_id))))) {
            throw new BusinessRuleException('This offline punch is too old or its device clock is wrong. Please raise an attendance correction.', 'OFFLINE_TOO_OLD');
        }
        [$fence, $site] = $this->geofence($employee, $data['latitude'] ?? null, $data['longitude'] ?? null, $data['accuracy'] ?? null, $data['source']);
        if (Setting::get('attendance.require_geofence', $employee->company_id, $employee->branch_id) && in_array($data['source'], ['web', 'mobile'], true) && $employee->employment_category === 'office' && $fence !== 'inside') {
            throw new BusinessRuleException('You are outside the approved work location. Use outdoor duty, customer site or an attendance correction instead.', 'OUTSIDE_GEOFENCE');
        }
        if (Setting::get('attendance.require_selfie', $employee->company_id, $employee->branch_id) && $data['source'] === 'mobile' && empty($data['selfie_path'])) {
            throw new BusinessRuleException('A selfie is required to mark attendance.', 'SELFIE_REQUIRED');
        }

        return DB::transaction(function () use ($employee, $data, $offline, $at, $deviceTime, $fence, $site) {
            // Serialise punches per employee so a double tap cannot create two rows.
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();
            $window = (int) Setting::get('attendance.duplicate_window_seconds', $employee->company_id, $employee->branch_id);
            $duplicate = AttendancePunch::query()->where('employee_id', $employee->id)->where('punch_type', $data['type'])->where('verification_status', '!=', 'rejected')
                ->whereBetween('punched_at', [$at->subSeconds($window), $at->addSeconds($window)])->first();
            if ($duplicate) {
                return $duplicate;
            }
            $workDate = $this->workDateFor($employee, $at);
            $this->assertUnlocked($employee, $workDate);
            try {
                $punch = AttendancePunch::query()->create([
                    'uuid' => $data['uuid'], 'employee_id' => $employee->id, 'punch_type' => $data['type'], 'source' => $data['source'], 'device_uuid' => $data['device_uuid'] ?? null,
                    'punched_at' => $at, 'server_received_at' => now(), 'device_time' => $deviceTime, 'latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null, 'accuracy_m' => $data['accuracy'] ?? null,
                    'geofence_status' => $fence, 'matched_site' => $site, 'selfie_path' => $data['selfie_path'] ?? null, 'sync_status' => $offline ? 'offline_synced' : 'online',
                    'verification_status' => $offline ? 'pending' : 'verified', 'remarks' => $data['remarks'] ?? null,
                ]);
            } catch (UniqueConstraintViolationException) {
                return AttendancePunch::query()->where('uuid', $data['uuid'])->firstOrFail();
            }
            $day = $this->calculate($employee, $workDate);
            $this->outbox->changed('attendance', 'attendance_days', $day->id, $employee->id);
            if ($data['type'] === 'in' && $day->late_minutes > 0 && $day->first_in?->equalTo($at->startOfSecond())) {
                $this->outbox->notify('attendance.late', [$employee->user?->id, $employee->reportingManager?->user?->id], ['employee' => $employee->full_name, 'minutes' => $day->late_minutes], '/attendance', 'attendance_days', $day->id);
            }

            return $punch;
        });
    }

    public function verify(AttendancePunch $punch, bool $accept, int $userId, ?string $remarks = null): void
    {
        DB::transaction(function () use ($punch, $accept, $userId, $remarks) {
            $date = $this->workDateFor($punch->employee, CarbonImmutable::parse($punch->punched_at));
            $this->assertUnlocked($punch->employee, $date);
            $punch->update(['verification_status' => $accept ? 'verified' : 'rejected', 'verified_by' => $userId, 'remarks' => $remarks ?? $punch->remarks]);
            $this->calculate($punch->employee, $date);
        });
    }

    public function shiftFor(Employee $employee, string $date): Shift
    {
        $roster = ShiftRoster::query()->with('shift')->where('employee_id', $employee->id)->where('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))->orderByDesc('effective_from')->orderByDesc('id')->first();

        return $roster?->shift ?? Shift::query()->where('is_active', true)->orderByRaw("type = 'general' desc")->orderBy('id')->first()
            ?? throw new BusinessRuleException('No shift is configured.', 'NO_SHIFT');
    }

    /** A 02:00 punch on a night shift belongs to the previous work date. */
    public function workDateFor(Employee $employee, CarbonImmutable $utc): string
    {
        $local = $utc->setTimezone(Clock::tz());
        foreach ([$local->subDay()->toDateString(), $local->toDateString()] as $date) {
            [$from, $to] = $this->window($this->shiftFor($employee, $date), $date);
            if ($local->betweenIncluded($from, $to->subSecond())) {
                return $date;
            }
        }

        return $local->toDateString();
    }

    public function calculate(Employee $employee, string $date): AttendanceDay
    {
        $day = AttendanceDay::query()->where('employee_id', $employee->id)->where('work_date', $date)->first() ?? new AttendanceDay(['employee_id' => $employee->id, 'work_date' => $date]);
        if ($day->is_locked) {
            return $day;
        }
        $shift = $this->shiftFor($employee, $date);
        [$from, $to] = $this->window($shift, $date);
        $punches = AttendancePunch::query()->where('employee_id', $employee->id)->where('verification_status', 'verified')
            ->where('punched_at', '>=', $from->utc())->where('punched_at', '<', $to->utc())->orderBy('punched_at')->orderBy('id')->get()
            ->map(fn ($p) => ['type' => $p->punch_type, 'at' => CarbonImmutable::parse($p->punched_at)]);
        $correction = AttendanceRegularization::query()->where('employee_id', $employee->id)->where('work_date', $date)->where('status', 'approved')->orderByDesc('id')->first();
        $facts = [
            'punches' => $punches->all(), 'date' => $date,
            'corrected_in' => $correction?->requested_in, 'corrected_out' => $correction?->requested_out,
            'day_type' => $this->dayType($employee, $date),
            'leave' => LeaveRequest::query()->with('leaveType')->where('employee_id', $employee->id)->where('status', 'approved')->where('from_date', '<=', $date)->where('to_date', '>=', $date)->first(),
            'duty' => OutdoorDuty::query()->where('employee_id', $employee->id)->where('status', 'approved')->where('from_date', '<=', $date)->where('to_date', '>=', $date)->first(),
        ];
        $day->fill(AttendanceCalculator::day($shift, $facts, Clock::today()) + ['shift_id' => $shift->id, 'is_regularized' => $correction !== null])->save();

        return $day;
    }

    public function dayType(Employee $employee, string $date): string
    {
        $branch = $employee->branch;
        $holiday = Holiday::query()->where('company_id', $employee->company_id)->where('holiday_date', $date)->where('type', '!=', 'optional')
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))
            ->where(fn ($q) => $q->whereNull('state')->orWhere('state', $branch->state))->exists();
        if ($holiday) {
            return 'holiday';
        }
        $roster = ShiftRoster::query()->where('employee_id', $employee->id)->where('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))->orderByDesc('effective_from')->first();

        return self::isWeeklyOff($roster?->weekly_offs ?: $branch->weekly_offs ?: ['sun'], CarbonImmutable::parse($date)) ? 'weekly_off' : 'working';
    }

    /** Entries: "sun" (every Sunday) or "sat2" (second Saturday of the month). */
    public static function isWeeklyOff(array $rules, CarbonImmutable $date): bool
    {
        $name = strtolower($date->format('D'));

        return in_array($name, $rules, true) || in_array($name.(intdiv($date->day - 1, 7) + 1), $rules, true);
    }

    /** Recalculate everyone for a date: fills absences, weekly offs and holidays for people with no punches. */
    public function reconcile(string $date): int
    {
        $count = 0;
        Employee::query()->working()->where(fn ($q) => $q->whereNull('joining_date')->orWhere('joining_date', '<=', $date))->with('branch')->chunkById(100, function ($employees) use ($date, &$count) {
            foreach ($employees as $employee) {
                $day = $this->calculate($employee, $date);
                $count++;
                if (in_array($day->status, ['absent', 'missing_punch'], true) && $date === Clock::now()->subDay()->toDateString()) {
                    $this->outbox->notify('attendance.missing', [$employee->user?->id, $employee->reportingManager?->user?->id], ['employee' => $employee->full_name, 'date' => CarbonImmutable::parse($date)->format('d/m/Y')], '/attendance', 'attendance_days', $day->id);
                }
            }
        });

        return $count;
    }

    public function lockMonth(int $companyId, string $month, int $userId): void
    {
        $end = CarbonImmutable::parse("$month-01")->endOfMonth()->toDateString();
        if ($end >= Clock::today()) {
            throw new BusinessRuleException('Attendance can be locked after the month has ended.', 'MONTH_NOT_OVER', 'month');
        }
        $pending = AttendancePunch::query()->where('verification_status', 'pending')->whereBetween('punched_at', ["$month-01", "$end 23:59:59"])->whereHas('employee', fn ($q) => $q->where('company_id', $companyId))->count()
            + AttendanceRegularization::query()->whereNotIn('status', ['approved', 'rejected', 'cancelled', 'draft'])->whereBetween('work_date', ["$month-01", $end])->whereHas('employee', fn ($q) => $q->where('company_id', $companyId))->count();
        if ($pending > 0) {
            throw new BusinessRuleException("$pending punches or corrections for this month still need a decision.", 'PENDING_ITEMS', 'month');
        }
        foreach (Employee::query()->where('company_id', $companyId)->with('branch')->cursor() as $employee) {
            foreach ($this->employedDates($employee, $month) as $date) {
                $this->calculate($employee, $date);
            }
        }
        DB::transaction(function () use ($companyId, $month, $end, $userId) {
            AttendanceDay::query()->whereBetween('work_date', ["$month-01", $end])->whereHas('employee', fn ($q) => $q->where('company_id', $companyId))->update(['is_locked' => true]);
            AttendancePeriod::query()->updateOrCreate(['company_id' => $companyId, 'month' => $month], ['locked_at' => now(), 'locked_by' => $userId]);
        });
    }

    public function unlockMonth(int $companyId, string $month): void
    {
        if (DB::table('payroll_periods')->where(['company_id' => $companyId, 'month' => $month])->whereIn('status', ['approved', 'locked', 'paid'])->exists()) {
            throw new BusinessRuleException('Payroll for this month is already approved; post an adjustment instead.', 'PAYROLL_FINAL');
        }
        AttendanceDay::query()->whereBetween('work_date', ["$month-01", CarbonImmutable::parse("$month-01")->endOfMonth()->toDateString()])->whereHas('employee', fn ($q) => $q->where('company_id', $companyId))->update(['is_locked' => false]);
        AttendancePeriod::query()->where(['company_id' => $companyId, 'month' => $month])->update(['locked_at' => null, 'locked_by' => null]);
    }

    /** @return list<string> */
    public function employedDates(Employee $employee, string $month): array
    {
        $date = CarbonImmutable::parse("$month-01");
        $end = $date->endOfMonth();
        $dates = [];
        while ($date->lte($end)) {
            $d = $date->toDateString();
            if ((! $employee->joining_date || $d >= $employee->joining_date->toDateString()) && (! $employee->last_working_day || $d <= $employee->last_working_day->toDateString())) {
                $dates[] = $d;
            }
            $date = $date->addDay();
        }

        return $dates;
    }

    public function assertUnlocked(Employee $employee, string $date): void
    {
        if (AttendancePeriod::query()->where(['company_id' => $employee->company_id, 'month' => substr($date, 0, 7)])->whereNotNull('locked_at')->exists()) {
            throw new BusinessRuleException('Attendance for '.substr($date, 0, 7).' is locked.', 'ATTENDANCE_LOCKED');
        }
    }

    /** @return array{0: string, 1: ?string} */
    public function geofence(Employee $employee, mixed $lat, mixed $lng, mixed $accuracy, string $source): array
    {
        if ($lat === null || $lng === null) {
            return ['not_checked', null];
        }
        if ($accuracy !== null && (float) $accuracy > (float) Setting::get('attendance.max_accuracy_m', $employee->company_id, $employee->branch_id)) {
            return ['outside', null];
        }
        $places = collect([$employee->branch])->filter(fn ($b) => $b?->latitude !== null)->map(fn ($b) => [$b->name, $b->latitude, $b->longitude, $b->geofence_radius_m]);
        if ($source === 'customer_site' || $employee->employment_category !== 'office') {
            // Bounding box first (about 5 km) so the distance check stays cheap with thousands of sites.
            $places = $places->merge(CustomerSite::query()->where('company_id', $employee->company_id)->where('is_approved', true)->whereBetween('latitude', [$lat - 0.05, $lat + 0.05])->whereBetween('longitude', [$lng - 0.05, $lng + 0.05])->get()
                ->map(fn ($s) => [$s->customer_name.' - '.$s->site_name, $s->latitude, $s->longitude, $s->geofence_radius_m]));
        }
        if ($places->isEmpty()) {
            return ['not_checked', null];
        }
        foreach ($places as [$name, $pLat, $pLng, $radius]) {
            if (self::distance((float) $lat, (float) $lng, (float) $pLat, (float) $pLng) <= $radius) {
                return ['inside', $name];
            }
        }

        return ['outside', null];
    }

    /** Haversine, metres. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 12742000 * asin(min(1, sqrt($a)));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function window(Shift $shift, string $date): array
    {
        $start = CarbonImmutable::parse("$date $shift->start_time", Clock::tz())->subMinutes(self::EARLY_WINDOW);

        return [$start, $start->addMinutes(self::DAY_WINDOW)];
    }
}
