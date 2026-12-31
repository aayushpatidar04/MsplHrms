<?php

namespace App\Models;

use App\Support\Auditable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'phone', 'employee_id', 'is_active', 'must_change_password', 'legacy_id'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    private ?array $temporary = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'two_factor_confirmed_at' => 'datetime', 'last_login_at' => 'datetime',
            'password' => 'hashed', 'two_factor_secret' => 'encrypted', 'is_active' => 'boolean', 'must_change_password' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function dataScopes(): HasMany
    {
        return $this->hasMany(UserDataScope::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /** Role permission or an unexpired temporary grant. */
    public function allows(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $this->temporary ??= TemporaryPermission::query()->where('user_id', $this->id)
            ->where('starts_at', '<=', now())->where('ends_at', '>=', now())->pluck('permission')->all();

        return $this->checkPermissionTo($permission) || in_array($permission, $this->temporary, true);
    }

    public function permissionNames(): array
    {
        $this->allows('dashboard.view');

        return $this->getAllPermissions()->pluck('name')->merge($this->temporary ?? [])->unique()->sort()->values()->all();
    }

    public function requiresTwoFactor(): bool
    {
        return (bool) config('hrms.two_factor_required') && $this->hasAnyRole(config('hrms.privileged_roles'));
    }

    public function label(): string
    {
        return $this->name;
    }
}
