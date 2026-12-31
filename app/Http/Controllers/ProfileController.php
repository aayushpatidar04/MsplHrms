<?php

namespace App\Http\Controllers;

use App\Domain\Security\Totp;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $setup = null;
        if (! $user->two_factor_confirmed_at) {
            $secret = $request->session()->get('2fa.setup') ?? tap(Totp::secret(), fn ($s) => $request->session()->put('2fa.setup', $s));
            $setup = ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email)];
        }

        return Inertia::render('Profile', [
            'account' => $user->only(['name', 'email', 'phone']), 'employeeId' => $user->employee_id, 'mustChange' => $user->must_change_password,
            'twoFactor' => ['enabled' => (bool) $user->two_factor_confirmed_at, 'required' => $user->requiresTwoFactor(), 'setup' => $setup],
            'devices' => $user->devices()->latest('last_seen_at')->get(['id', 'platform', 'model', 'app_version', 'last_seen_at', 'revoked_at']),
            'preferences' => NotificationTemplate::query()->distinct()->orderBy('category')->pluck('category')->map(fn ($c) => ['category' => $c, 'push' => true, 'email' => true] + [])->map(function ($row) use ($user) {
                $p = NotificationPreference::query()->where(['user_id' => $user->id, 'category' => $row['category']])->first();

                return $p ? ['category' => $row['category'], 'push' => $p->push, 'email' => $p->email] : $row;
            }),
        ]);
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()]]);
        $request->user()->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        Auth::logoutOtherDevices($data['password']);
        $request->user()->tokens()->delete();

        return back()->with('success', 'Password changed. Other sessions were signed out.');
    }

    public function enableTwoFactor(Request $request): RedirectResponse
    {
        $secret = $request->session()->get('2fa.setup');
        if (! $secret || ! Totp::verify($secret, (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'That code is not correct. Check the time on your phone.']);
        }
        $request->user()->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $request->session()->forget('2fa.setup');

        return back()->with('success', 'Two-step sign-in is on.');
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => 'required|current_password']);
        abort_if($request->user()->requiresTwoFactor(), 422, 'Your role requires two-step sign-in.');
        $request->user()->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

        return back()->with('success', 'Two-step sign-in is off.');
    }

    public function revokeDevice(Request $request, int $id): RedirectResponse
    {
        $device = $request->user()->devices()->findOrFail($id);
        $device->update(['revoked_at' => now(), 'token' => null]);
        $request->user()->tokens()->where('name', $device->device_uuid)->delete();

        return back()->with('success', 'Device signed out.');
    }

    public function preferences(Request $request): RedirectResponse
    {
        $rows = $request->validate(['preferences' => 'required|array', 'preferences.*.category' => 'required|string|max:50', 'preferences.*.push' => 'boolean', 'preferences.*.email' => 'boolean'])['preferences'];
        DB::transaction(fn () => collect($rows)->each(fn ($r) => NotificationPreference::query()->updateOrCreate(['user_id' => $request->user()->id, 'category' => $r['category']], ['push' => $r['push'], 'email' => $r['email']])));

        return back()->with('success', 'Preferences saved.');
    }
}
