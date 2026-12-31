<?php

namespace App\Http\Controllers\Api;

use App\Domain\Dashboard\DashboardService;
use App\Http\Controllers\AuthController;
use App\Models\AuditLog;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class SessionController extends ApiController
{
    public function login(Request $request): JsonResponse
    {
        $request->validate(['device_uuid' => 'required|string|max:100', 'platform' => 'required|in:android,ios,web', 'model' => 'nullable|string|max:255', 'app_version' => 'nullable|string|max:30', 'code' => 'nullable|digits:6']);
        $user = AuthController::attempt($request);
        if ($user->two_factor_confirmed_at) {
            if (! $request->filled('code')) {
                throw ValidationException::withMessages(['code' => 'Enter the 6-digit code from your authenticator app.']);
            }
            AuthController::checkCode($user, (string) $request->input('code'));
        }
        // One token per device: signing in again on the same phone replaces the old session.
        $user->tokens()->where('name', $request->input('device_uuid'))->delete();
        $user->devices()->updateOrCreate(['device_uuid' => $request->input('device_uuid')], $request->only(['platform', 'model', 'app_version']) + ['last_seen_at' => now(), 'revoked_at' => null]);
        $token = $user->createToken($request->input('device_uuid'), ['*'], now()->addDays((int) config('sanctum.mobile_token_days', 30)));
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLog::record('login', 'users', $user->id, [], ['device' => $request->input('model')], 'access');

        return $this->ok(['token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at, 'user' => $this->profile($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        $request->user()->devices()->where('device_uuid', $token->name)->update(['revoked_at' => now(), 'token' => null]);
        $token->delete();

        return $this->ok();
    }

    public function forgot(Request $request): JsonResponse
    {
        $email = strtolower($request->validate(['email' => 'required|email'])['email']);
        User::query()->where('email', $email)->where('is_active', true)->exists() && Password::sendResetLink(['email' => $email]);

        return $this->ok(['message' => 'If that address has a login, a reset link is on its way.']);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok($this->profile($request->user()));
    }

    public function dashboard(Request $request, DashboardService $dashboard): JsonResponse
    {
        return $this->ok($dashboard->data($request->user(), $request->validate(['branch_id' => 'nullable|integer', 'department_id' => 'nullable|integer'])));
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $d = $request->validate(['device_uuid' => 'required|string|max:100', 'platform' => 'required|in:android,ios,web', 'token' => 'nullable|string|max:4096', 'model' => 'nullable|string|max:255', 'app_version' => 'nullable|string|max:30']);
        // A phone handed to a colleague must stop receiving the previous person's notifications.
        DeviceToken::query()->where('user_id', '!=', $request->user()->id)->where(fn ($q) => $q->where('device_uuid', $d['device_uuid'])->when($d['token'] ?? null, fn ($q, $t) => $q->orWhere('token', $t)))->update(['token' => null, 'revoked_at' => now()]);
        $device = $request->user()->devices()->updateOrCreate(['device_uuid' => $d['device_uuid']], $d + ['last_seen_at' => now(), 'revoked_at' => null]);

        return $this->ok(['id' => $device->id], 201);
    }

    public function removeDevice(Request $request, int $id): JsonResponse
    {
        $device = $request->user()->devices()->findOrFail($id);
        $device->update(['revoked_at' => now(), 'token' => null]);
        $request->user()->tokens()->where('name', $device->device_uuid)->delete();

        return $this->ok();
    }

    private function profile(User $user): array
    {
        $e = $user->employee?->load(['branch', 'department', 'designation', 'reportingManager']);

        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'roles' => $user->getRoleNames(), 'permissions' => $user->permissionNames(), 'level' => app(DashboardService::class)->level($user),
            'employee' => $e ? ['id' => $e->id, 'code' => $e->employee_code, 'name' => $e->full_name, 'phone' => $e->phone, 'branch' => $e->branch?->name, 'department' => $e->department?->name, 'designation' => $e->designation?->name, 'manager' => $e->reportingManager?->full_name, 'category' => $e->employment_category, 'joining_date' => $e->joining_date?->toDateString()] : null];
    }
}
