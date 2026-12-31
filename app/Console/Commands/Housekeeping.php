<?php

namespace App\Console\Commands;

use App\Models\ReportRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Housekeeping extends Command
{
    protected $signature = 'hrms:housekeeping';

    protected $description = 'Remove expired report files, old read notifications, idempotency keys and relayed events.';

    public function handle(): int
    {
        foreach (ReportRun::query()->where('expires_at', '<', now())->whereNotNull('path')->get() as $run) {
            Storage::disk('local')->delete($run->path);
            $run->update(['path' => null]);
        }
        $deleted = DB::table('hrms_notifications')->whereNotNull('read_at')->where('created_at', '<', now()->subDays(180))->delete()
            + DB::table('idempotency_keys')->where('created_at', '<', now()->subDays(7))->delete()
            + DB::table('outbox_events')->whereNotNull('processed_at')->where('created_at', '<', now()->subDays(14))->delete()
            + DB::table('integration_logs')->where('created_at', '<', now()->subDays(90))->delete()
            + DB::table('personal_access_tokens')->where('expires_at', '<', now()->subDay())->delete();
        $this->line("removed $deleted rows");

        return self::SUCCESS;
    }
}
