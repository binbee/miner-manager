<?php

namespace App\Providers;

use App\Http\Controllers\Auth\TwoFactorChallengeController;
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

        RateLimiter::for('two-factor', function (Request $request): Limit {
            // Key by the account being verified, so guesses against one account are capped even if
            // they come from many IPs. Setup confirmation (logged in) and the login challenge
            // (pending) get separate buckets so one doesn't use up the other's attempts.
            $loggedInUserId = $request->user()?->getAuthIdentifier();
            $userId = $loggedInUserId
                ?? $request->session()->get(TwoFactorChallengeController::SESSION_KEY.'.user_id');
            $step = $loggedInUserId !== null ? 'confirm' : 'challenge';

            return Limit::perMinute(5)->by($userId !== null ? "{$step}:user:{$userId}" : "{$step}:ip:".$request->ip());
        });
    }
}
