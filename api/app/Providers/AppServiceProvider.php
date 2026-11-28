<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // The web app calls the API server-side on behalf of each visitor and
        // passes their address in X-Forwarded-For. It is only believed when the
        // caller is listed in TRUSTED_PROXIES.
        if ($proxies = config('xclone.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by(
            $request->user()?->id ?: $request->ip()
        ));

        RateLimiter::for('posting', fn (Request $request) => Limit::perMinute(30)->by(
            $request->user()?->id ?: $request->ip()
        ));
    }
}
