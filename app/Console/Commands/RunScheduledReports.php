<?php

namespace App\Console\Commands;

use App\Jobs\GenerateReport;
use App\Models\ReportRun;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Support\Clock;
use Illuminate\Console\Command;

class RunScheduledReports extends Command
{
    protected $signature = 'reports:scheduled';

    protected $description = 'Queue reports whose schedule is due. Each recipient gets a file built with their own access.';

    public function handle(): int
    {
        $today = Clock::now();
        foreach (ReportSchedule::query()->where('is_active', true)->get() as $s) {
            $due = match ($s->frequency) {
                'daily' => true, 'weekly' => $today->dayOfWeekIso === 1, default => $today->day === 1,
            };
            if (! $due || ($s->last_run_at && Clock::local($s->last_run_at)->toDateString() === $today->toDateString())) {
                continue;
            }
            foreach (User::query()->where('is_active', true)->whereIn('email', $s->recipients)->get() as $user) {
                $filters = ($s->filters ?? []) + ($s->frequency === 'monthly' ? ['month' => $today->subMonth()->format('Y-m')] : ['from' => $today->subDays($s->frequency === 'daily' ? 1 : 7)->toDateString(), 'to' => $today->subDay()->toDateString()]);
                $run = ReportRun::query()->create(['user_id' => $user->id, 'report_key' => $s->report_key, 'filters' => $filters, 'format' => $s->format, 'expires_at' => now()->addDays(7)]);
                GenerateReport::dispatch($run->id);
            }
            $s->update(['last_run_at' => now()]);
        }

        return self::SUCCESS;
    }
}
