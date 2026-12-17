<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('pool-change', function (Request $request): Limit {
            $user = $request->user();

            // The route sits behind auth, so the IP fallback only guards against misconfiguration.
            return Limit::perMinute(10)->by($user ? 'user:'.$user->getAuthIdentifier() : 'ip:'.$request->ip());
        });

        RateLimiter::for('avatar-upload', function (Request $request): Limit {
            $user = $request->user();

            // Decoding and re-encoding images is CPU- and memory-heavy, so keep this tight.
            return Limit::perMinute(5)->by($user ? 'user:'.$user->getAuthIdentifier() : 'ip:'.$request->ip());
        });
    }
}
