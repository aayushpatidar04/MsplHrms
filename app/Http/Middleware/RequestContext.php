<?php

namespace App\Http\Middleware;

use App\Support\Correlation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Correlation id on every request, plus browser security headers. */
class RequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = Correlation::set($request->header('X-Request-Id'));
        Context::add('request_id', $id);
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        $response->headers->add(['X-Request-Id' => $id, 'X-Frame-Options' => 'DENY', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Permissions-Policy' => 'geolocation=(self), camera=(self), microphone=()']);
        // Horizon brings its own inline scripts; Vite's development server runs on another port.
        if (! $request->is('horizon*') && ! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self' ".$this->socket()."; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function socket(): string
    {
        $o = config('reverb.apps.apps.0.options');

        return (($o['scheme'] ?? 'https') === 'https' ? 'wss' : 'ws').'://'.($o['host'] ?? 'localhost').':'.($o['port'] ?? 443);
    }
}
