<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // scoped: re-read for every request / queued job, so long-running workers see admin changes.
        $this->app->scoped(Settings::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Gate::define('admin', fn (User $user) => $user->is_admin === true);

        RateLimiter::for('checkout', fn (Request $r) => [
            Limit::perMinute(8)->by('co:'.$r->ip()),
            Limit::perHour(40)->by('coh:'.$r->ip()),
        ]);
        RateLimiter::for('tracking', fn (Request $r) => Limit::perMinute(90)->by('tr:'.$r->ip()));
        RateLimiter::for('behavior', fn (Request $r) => Limit::perMinute(40)->by('bh:'.$r->ip()));
        RateLimiter::for('abandoned', fn (Request $r) => Limit::perMinute(6)->by('ab:'.$r->ip()));
        RateLimiter::for('admin-login', fn (Request $r) => Limit::perMinute(5)->by('al:'.$r->ip().'|'.strtolower((string) $r->input('email'))));
    }
}
