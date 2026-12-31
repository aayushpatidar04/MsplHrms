<?php

namespace App\Domain\Notifications;

use App\Events\RecordChanged;
use App\Models\Employee;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class OutboxRelay
{
    public function __construct(private NotificationEngine $notifications) {}

    public function run(int $limit = 200): int
    {
        $done = 0;
        $ids = OutboxEvent::query()->whereNull('processed_at')->where('attempts', '<', 8)->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $done += (int) DB::transaction(function () use ($id) {
                $event = OutboxEvent::query()->whereKey($id)->whereNull('processed_at')->lockForUpdate()->first();
                if (! $event) {
                    return false;
                }
                try {
                    DB::transaction(fn () => $this->handle($event));
                    $event->update(['processed_at' => now(), 'attempts' => $event->attempts + 1, 'last_error' => null]);

                    return true;
                } catch (Throwable $e) {
                    report($e);
                    $event->update(['attempts' => $event->attempts + 1, 'last_error' => Str::limit($e->getMessage(), 500)]);

                    return false;
                }
            });
        }

        return $done;
    }

    private function handle(OutboxEvent $event): void
    {
        $p = $event->payload;
        if (str_starts_with($event->topic, 'notify.')) {
            $this->notifications->deliver(substr($event->topic, 7), $p['user_ids'], $p['vars'] ?? [], $p['link'] ?? null, $p['type'] ?? null, $p['id'] ?? null);
            $this->broadcast($event, array_map(fn ($id) => "user.$id", $p['user_ids']));

            return;
        }
        $channels = array_map(fn ($id) => "user.$id", $p['user_ids'] ?? []);
        if ($employee = Employee::query()->with('user:id,employee_id')->find($p['employee_id'] ?? null)) {
            $channels = [...$channels, "company.$employee->company_id", "branch.$employee->branch_id", "department.$employee->department_id"];
            if ($employee->reporting_manager_id) {
                $channels[] = "team.$employee->reporting_manager_id";
            }
            if ($employee->user) {
                $channels[] = 'user.'.$employee->user->id;
            }
        }
        $this->broadcast($event, array_values(array_unique($channels)));
    }

    private function broadcast(OutboxEvent $event, array $channels): void
    {
        if ($channels !== []) {
            RecordChanged::dispatch($channels, $event->event_id, preg_replace('/^(changed|notify)\./', '', $event->topic),
                $event->payload['type'] ?? null, $event->payload['id'] ?? null, $event->occurred_at->toIso8601String());
        }
    }
}
