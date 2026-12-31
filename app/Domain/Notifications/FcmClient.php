<?php

namespace App\Domain\Notifications;

use App\Models\HrmsNotification;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Firebase Cloud Messaging HTTP v1, authenticated with a service account kept outside the repository. */
class FcmClient
{
    public function configured(): bool
    {
        $path = config('services.fcm.credentials');

        return $path && is_readable($path);
    }

    /** @return array{status: string, id?: string, error?: string, invalid?: bool} */
    public function send(string $token, HrmsNotification $n): array
    {
        $account = $this->account();
        $response = Http::withToken($this->accessToken($account))->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$account['project_id']}/messages:send", ['message' => [
                'token' => $token,
                // Title and body come from templates that never contain salary, bank, medical or disciplinary detail.
                'notification' => ['title' => $n->title, 'body' => $n->body],
                'data' => ['notification_id' => (string) $n->id, 'link' => (string) $n->deep_link, 'category' => $n->category],
                'android' => ['priority' => in_array($n->priority, ['high', 'critical'], true) ? 'HIGH' : 'NORMAL', 'notification' => ['channel_id' => $n->priority === 'critical' ? 'critical' : $n->category]],
                'apns' => ['headers' => ['apns-priority' => in_array($n->priority, ['high', 'critical'], true) ? '10' : '5'], 'payload' => ['aps' => ['sound' => 'default']]],
            ]]);
        if ($response->successful()) {
            return ['status' => 'sent', 'id' => $response->json('name')];
        }
        $code = $response->json('error.details.0.errorCode') ?? $response->json('error.status');
        if ($response->status() === 429 || $response->serverError()) {
            throw new RuntimeException("FCM temporarily unavailable: $code");
        }
        if ($response->status() === 401) {
            Cache::forget('fcm.token');
            throw new RuntimeException('FCM rejected the access token.');
        }

        return ['status' => 'failed', 'error' => (string) $code, 'invalid' => $code === 'UNREGISTERED' || $response->status() === 404];
    }

    private function account(): array
    {
        return json_decode(file_get_contents(config('services.fcm.credentials')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function accessToken(array $account): string
    {
        return Cache::remember('fcm.token', 3000, function () use ($account) {
            $now = time();
            $jwt = JWT::encode(['iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => $account['token_uri'], 'iat' => $now, 'exp' => $now + 3600], $account['private_key'], 'RS256');

            return Http::asForm()->timeout(10)->post($account['token_uri'], ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt])->throw()->json('access_token');
        });
    }
}
