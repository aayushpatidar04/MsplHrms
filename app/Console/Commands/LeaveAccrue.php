<?php

namespace App\Console\Commands;

use App\Domain\Leave\LeaveService;
use App\Support\Clock;
use Illuminate\Console\Command;

class LeaveAccrue extends Command
{
    protected $signature = 'leave:accrue {--date=} {--close-year= : close this leave year first (carry forward and lapse)}';

    protected $description = 'Credit leave for the month. Each credit is posted once however often this runs.';

    public function handle(LeaveService $leave): int
    {
        if ($year = $this->option('close-year')) {
            $this->line('closed balances: '.$leave->closeYear((int) $year));
        }
        $this->line('credits: '.$leave->accrue($this->option('date') ?: Clock::today()));

        return self::SUCCESS;
    }
}
