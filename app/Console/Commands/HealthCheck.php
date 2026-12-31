<?php

namespace App\Console\Commands;

use App\Models\NotificationDelivery;
use App\Models\OutboxEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

class HealthCheck extends Command
{
    protected $signature = 'hrms:health {--json}';

    protected $description = 'Check the database, Redis, Horizon, Reverb, queues and undelivered events. Exit code 1 when something is wrong.';

    public function handle(MasterSupervisorRepository $masters): int
    {
        $check = function (callable $test): string {
            try {
                return $test();
            } catch (Throwable $e) {
                return 'FAIL '.$e->getMessage();
            }
        };
        $results = [
            'database' => $check(fn () => DB::select('select 1') ? 'ok' : 'FAIL'),
            'redis' => $check(fn () => Cache::put('health', 1, 5) ? 'ok' : 'FAIL'),
            'horizon' => $check(fn () => collect($masters->all())->contains(fn ($m) => $m->status === 'running') ? 'ok' : 'FAIL not running'),
            'reverb' => $check(function () {
                $s = @fsockopen(config('reverb.servers.reverb.host') === '0.0.0.0' ? '127.0.0.1' : config('reverb.servers.reverb.host'), (int) config('reverb.servers.reverb.port'), $n, $e, 2);

                return $s ? 'ok' : "FAIL $e";
            }),
            'queues' => $check(function () {
                $late = collect(['critical' => 20, 'realtime' => 500, 'push' => 1000, 'notifications' => 2000])->filter(fn ($max, $q) => Queue::connection('redis')->size($q) > $max)->keys();

                return $late->isEmpty() ? 'ok' : 'FAIL backlog on '.$late->implode(', ');
            }),
            'outbox' => $check(fn () => ($n = OutboxEvent::query()->whereNull('processed_at')->where('created_at', '<', now()->subMinutes(10))->count()) ? "FAIL $n events waiting over 10 minutes" : 'ok'),
            'failed jobs (24 h)' => $check(fn () => ($n = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count()) ? "WARN $n" : 'ok'),
            'failed notifications (24 h)' => $check(fn () => ($n = NotificationDelivery::query()->where('status', 'failed')->where('created_at', '>', now()->subDay())->count()) ? "WARN $n" : 'ok'),
        ];
        $this->option('json') ? $this->line(json_encode($results)) : $this->table(['Check', 'Result'], collect($results)->map(fn ($v, $k) => [$k, $v])->values()->all());

        return collect($results)->contains(fn ($r) => str_starts_with($r, 'FAIL')) ? self::FAILURE : self::SUCCESS;
    }
}
