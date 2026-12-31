<?php

namespace App\Jobs;

use App\Domain\Notifications\FcmClient;
use App\Models\NotificationDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class DeliverNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public int $deliveryId) {}

    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(FcmClient $fcm): void
    {
        $delivery = NotificationDelivery::query()->with(['hrmsNotification.user', 'deviceToken'])->find($this->deliveryId);
        if (! $delivery || $delivery->status === 'sent') {
            return;
        }
        $delivery->increment('attempts');
        $notification = $delivery->hrmsNotification;
        if ($delivery->channel === 'email') {
            $url = $notification->deep_link ? url($notification->deep_link) : url('/');
            Mail::raw("$notification->body\n\nOpen in MSPL HRMS: $url", fn ($m) => $m->to($notification->user->email)->subject($notification->title));
            $delivery->update(['status' => 'sent', 'sent_at' => now()]);

            return;
        }
        if (! $fcm->configured() || ! $delivery->deviceToken?->token) {
            $delivery->update(['status' => 'skipped', 'error' => 'Firebase is not configured or the device has no token.']);

            return;
        }
        $result = $fcm->send($delivery->deviceToken->token, $notification);
        if ($result['invalid'] ?? false) {
            $delivery->deviceToken->update(['token' => null, 'revoked_at' => now()]);
        }
        $delivery->update(['status' => $result['status'], 'provider_id' => $result['id'] ?? null, 'error' => $result['error'] ?? null, 'sent_at' => $result['status'] === 'sent' ? now() : null]);
    }

    public function failed(?Throwable $e): void
    {
        NotificationDelivery::query()->whereKey($this->deliveryId)->update(['status' => 'failed', 'error' => Str::limit((string) $e?->getMessage(), 500)]);
    }
}
