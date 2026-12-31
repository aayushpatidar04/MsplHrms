<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Deactivated people are signed out at once; privileged roles must finish two-step sign-in set-up. */
class EnsureAccountReady
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user->is_active) {
            if ($request->is('api/*')) {
                $user->currentAccessToken()?->delete();

                return response()->json(['success' => false, 'error' => ['code' => 'ACCOUNT_DISABLED', 'message' => 'This login is disabled.']], 401);
            }
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }
        $pending = $user->must_change_password || ($user->requiresTwoFactor() && ! $user->two_factor_confirmed_at);
        if ($pending && ! $request->is('profile*', 'logout', 'api/v1/me', 'api/v1/auth/*')) {
            return $request->is('api/*')
                ? response()->json(['success' => false, 'error' => ['code' => 'ACCOUNT_SETUP_REQUIRED', 'message' => 'Finish account security set-up on the web application first.']], 403)
                : redirect()->route('profile')->with('error', $user->must_change_password ? 'Please choose a new password to continue.' : 'Your role requires two-step sign-in. Set it up to continue.');
        }

        return $next($request);
    }
}
