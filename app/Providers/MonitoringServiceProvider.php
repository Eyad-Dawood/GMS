<?php

namespace App\Providers;

use App\Enums\Auth\UserRole;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Console\Kernel as FoundationConsoleKernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class MonitoringServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap application monitoring and Pulse authorization services.
     */
    public function boot(): void
    {
        $this->configurePulseAuthorization();
        $this->configureMonitoring();
    }

    /**
     * Define the authorization gate for the Laravel Pulse dashboard.
     */
    protected function configurePulseAuthorization(): void
    {
        Gate::define('viewPulse', function (?User $user = null): bool {
            if ($this->app->environment('local') && config('monitoring.pulse_local_public', false)) {
                return true;
            }

            return $user !== null
                && in_array($user->role, [UserRole::ADMIN, UserRole::SUPER_ADMIN], true);
        });
    }

    /**
     * Register configurable query, command, and lazy-loading monitors.
     */
    protected function configureMonitoring(): void
    {
        if (! config('monitoring.enabled', true)) {
            return;
        }

        $channel = (string) (config('monitoring.log_channel') ?: config('logging.default'));

        $this->configureSlowQueryMonitoring($channel);
        $this->configureSlowCommandMonitoring($channel);
        $this->configureLazyLoadingMonitoring($channel);
    }

    /**
     * Log slow SQL queries exceeding the configured threshold.
     */
    protected function configureSlowQueryMonitoring(string $channel): void
    {
        if (! config('monitoring.slow_queries.enabled', true)) {
            return;
        }

        $thresholdMs = (int) config('monitoring.slow_queries.threshold_ms', 100);

        DB::listen(function (QueryExecuted $query) use ($channel, $thresholdMs): void {
            if ($query->time < $thresholdMs) {
                return;
            }

            // Avoid recursive logging on Pulse's own storage tables.
            if (preg_match('/(["`])pulse_[\w]+?\1/', $query->sql) === 1) {
                return;
            }

            Log::channel($channel)->warning('Slow database query detected', [
                'duration_ms' => round($query->time, 2),
                'threshold_ms' => $thresholdMs,
                'connection' => $query->connectionName,
                'sql' => $query->sql,
            ]);
        });
    }

    /**
     * Log Artisan commands whose lifecycle exceeds the configured threshold.
     */
    protected function configureSlowCommandMonitoring(string $channel): void
    {
        if (! $this->app->runningInConsole() || ! config('monitoring.slow_commands.enabled', true)) {
            return;
        }

        $thresholdMs = (int) config('monitoring.slow_commands.threshold_ms', 1000);
        $kernel = $this->app->make(ConsoleKernel::class);

        if (! $kernel instanceof FoundationConsoleKernel) {
            return;
        }

        $kernel->whenCommandLifecycleIsLongerThan(
            CarbonInterval::milliseconds($thresholdMs),
            function ($startedAt, $input, $status) use ($channel, $thresholdMs): void {
                Log::channel($channel)->warning('Slow console command detected', [
                    'command' => (string) $input,
                    'exit_code' => $status,
                    'threshold_ms' => $thresholdMs,
                ]);
            }
        );
    }

    /**
     * Log Eloquent lazy-loading violations when enabled.
     */
    protected function configureLazyLoadingMonitoring(string $channel): void
    {
        if (! config('monitoring.lazy_loading.log_warnings', false)) {
            return;
        }

        Model::preventLazyLoading();

        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) use ($channel): void {
            Log::channel($channel)->warning('Eloquent lazy loading detected', [
                'model' => $model::class,
                'relation' => $relation,
            ]);
        });
    }
}
