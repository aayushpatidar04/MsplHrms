<?php

namespace App\Domain\Effects;

use App\Domain\Attendance\AttendanceService;
use App\Models\ShiftRoster;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** Corrections, outdoor duty, work from home and shift changes all end in recalculated attendance. */
class AttendanceEffect extends SimpleEffect
{
    public function __construct(private AttendanceService $attendance) {}

    public function submitting(Model $s): array
    {
        $from = ($s->work_date ?? $s->from_date)->toDateString();
        $to = ($s->work_date ?? $s->to_date)->toDateString();
        if ($to < $from) {
            throw new BusinessRuleException('The end date is before the start date.', 'DATES', 'to_date');
        }
        if ($s->getTable() === 'attendance_regularizations') {
            if ($from > Clock::today()) {
                throw new BusinessRuleException('Attendance can only be corrected for past dates.', 'FUTURE_DATE', 'work_date');
            }
            if (! $s->requested_in && ! $s->requested_out) {
                throw new BusinessRuleException('Enter the correct in time, out time or both.', 'TIME_REQUIRED', 'requested_in');
            }
        }
        $this->attendance->assertUnlocked($s->employee, $from);

        return ['title' => match ($s->getTable()) {
            'attendance_regularizations' => 'Attendance correction', 'shift_change_requests' => 'Shift change', default => $s->type === 'work_from_home' ? 'Work from home' : 'Outdoor duty',
        }.': '.$s->employee->full_name.', '.CarbonImmutable::parse($from)->format('d/m/Y'), 'days' => (string) (CarbonImmutable::parse($from)->diffInDays($to) + 1)];
    }

    public function approved(Model $s, WorkflowInstance $instance): void
    {
        $from = CarbonImmutable::parse($s->work_date ?? $s->from_date);
        $to = CarbonImmutable::parse($s->work_date ?? $s->to_date);
        if ($s->getTable() === 'shift_change_requests') {
            ShiftRoster::query()->create(['employee_id' => $s->employee_id, 'shift_id' => $s->requested_shift_id, 'effective_from' => $from->toDateString(), 'effective_to' => $to->toDateString()]);
        }
        for ($d = $from; $d->lte($to) && $d->toDateString() <= Clock::today(); $d = $d->addDay()) {
            $this->attendance->calculate($s->employee, $d->toDateString());
        }
    }
}
