<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        TrustProxies::at(config('app.trusted_proxies', '*'));
        Password::defaults(fn (): Password => Password::min(8));
        $this->configureRateLimiting();
    }

    /**
     * Register centralized API rate limiters driven by config/rate_limiting.php.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => $this->resolvePerMinuteLimit(
            'api',
            60,
            (string) ($request->user()?->id ?: $request->ip())
        ));

        RateLimiter::for('sensitive', fn (Request $request): Limit => $this->resolvePerMinuteLimit(
            'sensitive',
            5,
            (string) ($request->user()?->id ?: $request->ip())
        ));

        RateLimiter::for('otp_resend', fn (Request $request): Limit => $this->resolvePerMinuteLimit(
            'otp_resend',
            3,
            (string) $request->ip()
        ));

        RateLimiter::for('auth_refresh', fn (Request $request): Limit => $this->resolvePerMinuteLimit(
            'auth_refresh',
            10,
            (string) ($request->user()?->id ?: $request->ip())
        ));

        RateLimiter::for('health', fn (Request $request): Limit => $this->resolvePerMinuteLimit(
            'health',
            120,
            (string) $request->ip()
        ));
    }

    /**
     * Resolve a per-minute rate limit from centralized configuration.
     */
    protected function resolvePerMinuteLimit(string $limiter, int $default, string $key): Limit
    {
        if (! config('rate_limiting.enabled', true)) {
            return Limit::none();
        }

        $maxAttempts = (int) config("rate_limiting.limiters.{$limiter}", $default);

        if ($maxAttempts <= 0) {
            return Limit::none();
        }

        return Limit::perMinute($maxAttempts)->by($key);
    }
}
