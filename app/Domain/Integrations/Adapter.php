<?php

namespace App\Domain\Integrations;

use App\Models\Integration;

interface Adapter
{
    /** @return array{provides: list<string>, needs: string, ready: bool} */
    public function describe(): array;

    /**
     * Fetch records changed since the cursor.
     *
     * @return array{records: list<array{type: string, id: string, employee: ?string, date: ?string, data: array}>, cursor: ?string}
     */
    public function pull(Integration $integration, ?string $cursor): array;
}
