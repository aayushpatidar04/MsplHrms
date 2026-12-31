<?php

namespace App\Domain\Notifications;

use App\Jobs\RelayOutbox;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Transactional outbox: the event row commits (or rolls back) with the business change,
 * and is only relayed to WebSockets and notification channels afterwards.
 */
class Outbox
{
    public function publish(string $topic, array $payload): void
    {
        OutboxEvent::query()->create(['event_id' => (string) Str::uuid(), 'topic' => $topic, 'payload' => $payload, 'occurred_at' => now()]);
        DB::afterCommit(fn () => RelayOutbox::dispatch());
    }

    /** Live-dashboard signal. Carries identifiers only; clients refetch through authorised APIs. */
    public function changed(string $topic, string $type, int $id, ?int $employeeId = null, array $userIds = []): void
    {
        $this->publish('changed.'.$topic, ['type' => $type, 'id' => $id, 'employee_id' => $employeeId, 'user_ids' => array_values(array_unique($userIds))]);
    }

    /** @param iterable<int|null> $userIds */
    public function notify(string $event, iterable $userIds, array $vars = [], ?string $link = null, ?string $type = null, ?int $id = null): void
    {
        $ids = collect($userIds)->filter()->unique()->values()->all();
        if ($ids !== []) {
            $this->publish('notify.'.$event, ['user_ids' => $ids, 'vars' => $vars, 'link' => $link, 'type' => $type, 'id' => $id]);
        }
    }
}
