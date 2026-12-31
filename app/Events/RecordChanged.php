<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class RecordChanged implements ShouldBroadcast
{
    use Dispatchable;

    public string $queue = 'realtime';

    /** @param list<string> $channels */
    public function __construct(private array $channels, public string $eventId, public string $topic, public ?string $type, public ?int $recordId, public string $occurredAt) {}

    public function broadcastOn(): array
    {
        return array_map(fn ($name) => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'record.changed';
    }

    public function broadcastWith(): array
    {
        return ['event_id' => $this->eventId, 'topic' => $this->topic, 'type' => $this->type, 'id' => $this->recordId, 'at' => $this->occurredAt];
    }
}
