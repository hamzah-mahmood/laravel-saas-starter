<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Invitation;
use App\Models\Project;
use App\Models\Tenant;
use App\Observers\AuditObserver;
use App\Policies\ProjectPolicy;
use App\Policies\TenantPolicy;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: a fresh instance per request / job, never shared across them (Octane-safe).
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        // Fail loudly in dev/test on lazy loading, silently-discarded attributes, missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Tenant::class, TenantPolicy::class);

        Project::observe(AuditObserver::class);
        Invitation::observe(AuditObserver::class);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
