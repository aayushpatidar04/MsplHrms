<?php

namespace App\Domain\Attendance;

use App\Models\Shift;
use App\Support\Clock;
use Carbon\CarbonImmutable;

/** Pure calculation: shift + facts in, attendance summary out. No database access. */
final class AttendanceCalculator
{
    /** @param array{punches: list<array{type: string, at: CarbonImmutable}>, date: string, corrected_in: ?string, corrected_out: ?string, day_type: string, leave: mixed, duty: mixed} $f */
    public static function day(Shift $shift, array $f, string $today): array
    {
        $start = CarbonImmutable::parse("{$f['date']} $shift->start_time", Clock::tz());
        $end = CarbonImmutable::parse("{$f['date']} $shift->end_time", Clock::tz());
        $end = $end->lte($start) || $shift->crosses_midnight ? $end->addDay() : $end;

        $punches = $f['punches'];
        if ($f['corrected_in'] || $f['corrected_out']) {
            $punches = self::applyCorrection($punches, $f, $start);
        }
        $firstIn = $lastOut = $openIn = $openBreak = null;
        $worked = $break = 0;
        foreach ($punches as $p) {
            switch ($p['type']) {
                case 'in':
                    $firstIn ??= $p['at'];
                    $openIn ??= $p['at'];
                    break;
                case 'out':
                    if ($openIn) {
                        $worked += self::minutes($openIn, $p['at']);
                        $openIn = null;
                    } elseif ($lastOut) {
                        // Second OUT without an IN between: the later one is the real departure.
                        $worked += self::minutes($lastOut, $p['at']);
                    }
                    if ($openBreak) {
                        $break += self::minutes($openBreak, $p['at']);
                        $openBreak = null;
                    }
                    $firstIn && $lastOut = $p['at'];
                    break;
                case 'break_out':
                    $openBreak ??= $p['at'];
                    break;
                case 'break_in':
                    if ($openBreak) {
                        $break += self::minutes($openBreak, $p['at']);
                        $openBreak = null;
                    }
            }
        }
        $worked = max(0, $worked - $break);
        $flexible = $shift->type === 'flexible';
        $working = $f['day_type'] === 'working';
        $late = $firstIn && ! $flexible && $working ? max(0, self::minutes($start->addMinutes($shift->grace_in_minutes), $firstIn)) : 0;
        $late = $late > 0 ? self::minutes($start, $firstIn) : 0;
        $early = $lastOut && ! $openIn && ! $flexible && $working && $lastOut->lt($end->subMinutes($shift->grace_out_minutes)) ? self::minutes($lastOut, $end) : 0;
        $overtime = ! $shift->overtime_allowed ? 0 : ($working ? max(0, $worked - $shift->overtime_after_minutes) : $worked);

        $inProgress = $openIn !== null && $f['date'] === $today;
        $status = match (true) {
            $firstIn === null => 'absent',
            $worked >= $shift->full_day_minutes, $inProgress => 'present',
            $openIn !== null => 'missing_punch',
            $worked >= $shift->half_day_minutes => 'half_day',
            default => 'absent',
        };
        $payable = ['present' => 100, 'half_day' => 50][$status] ?? 0;

        if (! $working) {
            // Paid rest day whether or not it was worked; extra work shows up as overtime.
            $status = $firstIn ? $status : $f['day_type'];
            $payable = 100;
        } elseif ($f['duty'] && $status !== 'present') {
            $status = $f['duty']->type === 'work_from_home' ? 'wfh' : 'outdoor_duty';
            $payable = 100;
            $late = $early = 0;
        } elseif ($f['leave']) {
            $paid = $f['leave']->leaveType->is_paid;
            if ($f['leave']->is_half_day) {
                $payable = min(100, $payable + ($paid ? 50 : 0));
                $status = $firstIn ? ($payable === 100 && $status !== 'present' ? 'half_day' : $status) : 'leave';
                $late = $early = 0;
            } elseif ($status !== 'present') {
                $status = 'leave';
                $payable = $paid ? 100 : 0;
            }
        }

        return [
            'first_in' => $firstIn?->utc(), 'last_out' => $openIn ? null : $lastOut?->utc(), 'worked_minutes' => $worked, 'break_minutes' => $break,
            'late_minutes' => $late, 'early_minutes' => $early, 'overtime_minutes' => $overtime, 'status' => $status, 'day_type' => $f['day_type'],
            'payable_fraction' => number_format($payable / 100, 2, '.', ''),
        ];
    }

    private static function applyCorrection(array $punches, array $f, CarbonImmutable $start): array
    {
        $at = function (string $time) use ($f, $start) {
            $t = CarbonImmutable::parse("{$f['date']} $time", Clock::tz());

            return $t->lt($start->subHours(6)) ? $t->addDay() : $t;
        };
        if ($f['corrected_in']) {
            $punches = array_values(array_filter($punches, fn ($p) => $p['type'] !== 'in'));
            array_unshift($punches, ['type' => 'in', 'at' => $at($f['corrected_in'])]);
        }
        if ($f['corrected_out']) {
            $punches = array_values(array_filter($punches, fn ($p) => $p['type'] !== 'out'));
            $punches[] = ['type' => 'out', 'at' => $at($f['corrected_out'])];
        }

        return $punches;
    }

    private static function minutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 60);
    }
}
