<?php

namespace App\Http\Controllers\Api;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthController extends Controller
{
    /**
     * Return application health status for uptime and readiness probes.
     */
    public function __invoke(): JsonResponse
    {
        if (! config('monitoring.health.enabled', true)) {
            throw new BusinessException(__('http-statuses.404'), HttpStatus::NOT_FOUND);
        }

        $checks = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
            'storage' => $this->checkStorage(),
        ];

        $healthy = ! in_array('fail', $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
            'timestamp' => now()->toIso8601String(),
        ], $healthy ? HttpStatus::OK->value : HttpStatus::SERVICE_UNAVAILABLE->value);
    }

    protected function checkDatabase(): string
    {
        try {
            DB::connection()->getPdo();

            return 'ok';
        } catch (Throwable $e) {
            Log::error('Health check failed: database', ['error' => $e->getMessage()]);

            return 'fail';
        }
    }

    protected function checkCache(): string
    {
        try {
            $key = 'health_check_'.uniqid('', true);
            Cache::put($key, 'ok', 10);
            $value = Cache::get($key);
            Cache::forget($key);

            return $value === 'ok' ? 'ok' : 'fail';
        } catch (Throwable $e) {
            Log::error('Health check failed: cache', ['error' => $e->getMessage()]);

            return 'fail';
        }
    }

    protected function checkStorage(): string
    {
        return is_writable(storage_path('logs')) ? 'ok' : 'fail';
    }
}
