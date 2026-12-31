<?php

namespace App\Console\Commands;

use App\Domain\Attendance\AttendanceService;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class AttendanceReconcile extends Command
{
    protected $signature = 'attendance:reconcile {--from= : first date, default yesterday} {--to= : last date, default yesterday}';

    protected $description = 'Calculate attendance for everyone, including absences, holidays and weekly offs.';

    public function handle(AttendanceService $service): int
    {
        $yesterday = Clock::now()->subDay()->toDateString();
        $to = CarbonImmutable::parse($this->option('to') ?: $yesterday);
        for ($d = CarbonImmutable::parse($this->option('from') ?: $yesterday); $d->lte($to); $d = $d->addDay()) {
            $this->line($d->toDateString().': '.$service->reconcile($d->toDateString()));
        }

        return self::SUCCESS;
    }
}
