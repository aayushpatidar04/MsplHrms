<?php

namespace App\Domain\Notifications;

use App\Jobs\DeliverNotification;
use App\Models\HrmsNotification;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Turns a business event into in-app, push and email messages using administrator-editable templates. */
class NotificationEngine
{
    public function deliver(string $event, array $userIds, array $vars, ?string $link, ?string $type, ?int $id): void
    {
        $templates = Cache::remember("hrms.templates.$event", 300, fn () => NotificationTemplate::query()->where('event', $event)->where('is_active', true)->get()->map->only(['channel', 'category', 'title', 'body', 'priority', 'conditions'])->keyBy('channel')->all());
        $base = $templates['in_app'] ?? null;
        if (! $base) {
            return;
        }
        foreach (User::query()->with('employee')->whereIn('id', $userIds)->where('is_active', true)->get() as $user) {
            if (! $this->matches($base['conditions'] ?? null, $user)) {
                continue;
            }
            $preference = NotificationPreference::query()->where('user_id', $user->id)->where('category', $base['category'])->first();
            $critical = $base['priority'] === 'critical';
            $notification = HrmsNotification::query()->create([
                'user_id' => $user->id, 'event' => $event, 'category' => $base['category'], 'priority' => $base['priority'],
                'title' => $this->render($base['title'], $vars), 'body' => $this->render($base['body'], $vars),
                'deep_link' => $link, 'record_type' => $type, 'record_id' => $id,
            ]);
            if (isset($templates['push']) && ($critical || ($preference?->push ?? true))) {
                foreach ($user->devices()->whereNull('revoked_at')->whereNotNull('token')->get() as $device) {
                    $this->queue($notification, 'push', $critical, $device->id);
                }
            }
            if (isset($templates['email']) && ($critical || ($preference?->email ?? true))) {
                $this->queue($notification, 'email', $critical);
            }
        }
    }

    private function queue(HrmsNotification $notification, string $channel, bool $critical, ?int $deviceId = null): void
    {
        $delivery = NotificationDelivery::query()->create(['hrms_notification_id' => $notification->id, 'channel' => $channel, 'device_token_id' => $deviceId]);
        DeliverNotification::dispatch($delivery->id)->onQueue($critical ? 'critical' : ($channel === 'push' ? 'push' : 'notifications'))->afterCommit();
    }

    private function matches(?array $conditions, User $user): bool
    {
        foreach ($conditions ?? [] as $field => $allowed) {
            $actual = $user->employee?->{$field};
            if ($allowed && ! in_array($actual, (array) $allowed, false)) {
                return false;
            }
        }

        return true;
    }

    private function render(string $text, array $vars): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), $text);
    }
}
