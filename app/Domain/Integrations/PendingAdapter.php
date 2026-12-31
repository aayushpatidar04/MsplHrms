<?php

namespace App\Domain\Integrations;

use App\Models\Integration;
use App\Support\BusinessRuleException;

/**
 * Stands in for a system whose API documentation has not been supplied. It never guesses an endpoint.
 * Replace it by implementing Adapter and registering the class in IntegrationManager::ADAPTERS.
 */
class PendingAdapter implements Adapter
{
    public function __construct(private array $provides) {}

    public function describe(): array
    {
        return ['provides' => $this->provides, 'needs' => 'API documentation and credentials from the vendor', 'ready' => false];
    }

    public function pull(Integration $integration, ?string $cursor): array
    {
        throw new BusinessRuleException("$integration->name has no adapter yet: its API documentation is needed. Data can be sent to the webhook or imported from Excel meanwhile.", 'ADAPTER_PENDING');
    }
}
