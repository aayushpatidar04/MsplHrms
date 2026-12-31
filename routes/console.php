<?php

use App\Jobs\SyncIntegration;
use App\Models\Integration;
use Cron\CronExpression;
use Illuminate\Support\Facades\Schedule;

$tz = config('hrms.timezone');

Schedule::command('hrms:chase')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('attendance:reconcile')->dailyAt('05:30')->timezone($tz)->withoutOverlapping(60)->onOneServer();
Schedule::command('leave:accrue')->monthlyOn(1, '00:30')->timezone($tz)->withoutOverlapping(60)->onOneServer();
Schedule::command('hrms:daily')->dailyAt('10:00')->timezone($tz)->withoutOverlapping(60)->onOneServer();
Schedule::command('reports:scheduled')->dailyAt('07:00')->timezone($tz)->withoutOverlapping(30)->onOneServer();
Schedule::command('hrms:housekeeping')->dailyAt('02:15')->timezone($tz)->withoutOverlapping(60)->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=48')->daily()->onOneServer();
Schedule::exec('bash '.base_path('scripts/backup.sh'))->dailyAt('01:30')->timezone($tz)->withoutOverlapping(120)->onOneServer()->when(fn () => (bool) config('hrms.backup_enabled'));
Schedule::call(function () {
    foreach (Integration::query()->where('is_enabled', true)->whereNotNull('sync_cron')->get() as $integration) {
        if ((new CronExpression($integration->sync_cron))->isDue(now()->setTimezone(config('hrms.timezone')))) {
            SyncIntegration::dispatch($integration->id);
        }
    }
})->name('integrations:sync')->everyMinute()->withoutOverlapping(5)->onOneServer();
