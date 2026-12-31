<?php

namespace App\Jobs;

use App\Domain\Integrations\IntegrationManager;
use App\Models\Integration;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncIntegration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function __construct(public int $integrationId)
    {
        $this->onConnection(config('queue.default') === 'redis' ? 'redis-long' : null)->onQueue('integrations');
    }

    public function uniqueId(): string
    {
        return (string) $this->integrationId;
    }

    public function handle(IntegrationManager $manager): void
    {
        $integration = Integration::query()->find($this->integrationId);
        $integration && $manager->sync($integration);
    }
}
