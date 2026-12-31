<?php

namespace App\Http\Controllers;

use App\Domain\Security\Totp;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('auth/Login');
    }

    /** Shared with the API login. */
    public static function attempt(Request $request): User
    {
        $data = $request->validate(['email' => 'required|string|max:255', 'password' => 'required|string|max:255']);
        $email = Str::lower(trim($data['email']));
        $keys = ["login|$email|".$request->ip() => 5, "login|$email" => 20];
        // Counts wrong passwords only: a whole office often shares one internet address.
        $address = 'login-address|'.$request->ip();
        foreach ($keys + [$address => 60] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minute(s).']);
            }
        }
        $user = User::query()->where('email', $email)->first();
        // The hash check always runs, so response time does not reveal which addresses exist.
        $valid = Hash::check($data['password'], $user?->password ?? cache()->rememberForever('login.dummy', fn () => Hash::make(Str::random(20))));
        if (! $user || ! $valid || ! $user->is_active) {
            foreach ([...array_keys($keys), $address] as $key) {
                RateLimiter::hit($key, 900);
            }
            AuditLog::record('login_failed', 'users', $user?->id, [], ['email' => $email], 'access');
            throw ValidationException::withMessages(['email' => 'These details do not match an active login.']);
        }
        foreach (array_keys($keys) as $key) {
            RateLimiter::clear($key);
        }

        return $user;
    }

    public function login(Request $request): RedirectResponse
    {
        $user = self::attempt($request);
        $request->session()->regenerate();
        if ($user->two_factor_confirmed_at) {
            $request->session()->put('2fa.user', $user->id);

            return redirect()->route('two-factor');
        }

        return $this->finish($request, $user, $request->boolean('remember'));
    }

    public function twoFactor(Request $request): Response|RedirectResponse
    {
        return $request->session()->has('2fa.user') ? Inertia::render('auth/TwoFactor') : redirect()->route('login');
    }

    public function verifyTwoFactor(Request $request): RedirectResponse
    {
        $user = User::query()->findOrFail($request->session()->get('2fa.user'));
        self::checkCode($user, (string) $request->validate(['code' => 'required|digits:6'])['code']);

        return $this->finish($request, $user);
    }

    public static function checkCode(User $user, string $code): void
    {
        $key = "2fa|$user->id";
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Wait 15 minutes.']);
        }
        // A code works once, even inside its 90-second window.
        if (! $user->two_factor_secret || ! Totp::verify($user->two_factor_secret, $code) || ! cache()->add("2fa.used|$user->id|$code", 1, 120)) {
            RateLimiter::hit($key, 900);
            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }
        RateLimiter::clear($key);
    }

    private function finish(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        Auth::login($user, $remember && ! $user->requiresTwoFactor());
        $request->session()->forget('2fa');
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLog::record('login', 'users', $user->id, module: 'access');

        return redirect()->intended('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        AuditLog::record('logout', 'users', $request->user()->id, module: 'access');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function forgot(): Response
    {
        return Inertia::render('auth/Forgot');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $email = Str::lower($request->validate(['email' => 'required|email'])['email']);
        User::query()->where('email', $email)->where('is_active', true)->exists() && Password::sendResetLink(['email' => $email]);

        return back()->with('success', 'If that address has a login, a reset link is on its way.');
    }

    public function reset(Request $request, string $token): Response
    {
        return Inertia::render('auth/Reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function storeReset(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()]]);
        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'must_change_password' => false])->save();
            $user->tokens()->delete();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return redirect()->route('login')->with('success', 'Password changed. Please sign in.');
    }
}
