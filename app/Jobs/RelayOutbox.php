<?php

namespace App\Jobs;

use App\Domain\Notifications\OutboxRelay;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RelayOutbox implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 60;

    public function __construct()
    {
        $this->onQueue('realtime');
    }

    public function backoff(): array
    {
        return [2, 10, 30];
    }

    public function handle(OutboxRelay $relay): void
    {
        while ($relay->run() >= 200);
    }
}
