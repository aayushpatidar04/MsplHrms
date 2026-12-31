<?php

namespace App\Providers;

use App\Domain\Security\DataScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One instance per request or job, so reach is resolved once and never leaks between users.
        $this->app->scoped(DataScope::class);
    }

    public function boot(): void
    {
        TrustProxies::at(config('hrms.trusted_proxies'));
        Date::use(CarbonImmutable::class);
        Model::preventLazyLoading(false);
        Model::preventAccessingMissingAttributes(false);
        DB::prohibitDestructiveCommands($this->app->isProduction());
        $this->app->isProduction() && URL::forceHttps();
        Relation::morphMap(collect(config('hrms_schema'))->map(fn ($t) => $t['model'])->all() + ['users' => User::class]);
        Gate::before(fn (User $user, string $ability) => str_contains($ability, '.') && $user->allows($ability) ? true : null);
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('hrms.api_rate_limit'))->by($request->user()?->id ?: $request->ip()));
    }
}
