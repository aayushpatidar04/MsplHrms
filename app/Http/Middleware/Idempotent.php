<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Replays the stored response when a mobile client retries a write with the same Idempotency-Key. */
class Idempotent
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || ! $request->isMethod('POST') || ! $request->user()) {
            return $next($request);
        }
        if (! preg_match('/^[A-Za-z0-9_-]{8,100}$/', $key)) {
            return response()->json(['success' => false, 'error' => ['code' => 'IDEMPOTENCY_KEY', 'message' => 'Invalid Idempotency-Key.']], 422);
        }
        $where = ['user_id' => $request->user()->id, 'key' => $key];
        $hash = hash('sha256', $request->method().$request->path().json_encode($request->except(array_keys($request->allFiles()))));
        $lock = Cache::lock('idem.'.implode('.', $where), 30);
        if (! $lock->get()) {
            return response()->json(['success' => false, 'error' => ['code' => 'IN_PROGRESS', 'message' => 'The same request is still being processed.']], 409);
        }
        try {
            if ($stored = IdempotencyKey::query()->where($where)->first()) {
                return $stored->request_hash === $hash
                    ? response($stored->response, $stored->status_code, ['Content-Type' => 'application/json', 'Idempotent-Replay' => 'true'])
                    : response()->json(['success' => false, 'error' => ['code' => 'IDEMPOTENCY_MISMATCH', 'message' => 'This key was used for a different request.']], 422);
            }
            $response = $next($request);
            if ($response->getStatusCode() < 500 && $response->getStatusCode() !== 429) {
                IdempotencyKey::query()->create($where + ['route' => $request->path(), 'request_hash' => $hash, 'status_code' => $response->getStatusCode(), 'response' => $response->getContent()]);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }
}
