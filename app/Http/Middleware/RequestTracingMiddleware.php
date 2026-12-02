<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RequestTracingMiddleware
{
    /**
     * Handle an incoming request and attach tracing and slow-request monitoring.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('monitoring.enabled')) {
            return $next($request);
        }

        $startedAt = hrtime(true);
        $tracingEnabled = (bool) config('monitoring.request_tracing.enabled', true);
        $headerName = (string) config('monitoring.request_tracing.header', 'X-Request-Id');
        $requestId = $tracingEnabled ? $this->resolveRequestId($request, $headerName) : null;

        if ($requestId !== null) {
            $request->attributes->set('request_id', $requestId);

            Log::shareContext([
                'request_id' => $requestId,
                'method' => $request->method(),
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
        }

        $response = $next($request);

        if ($requestId !== null) {
            $response->headers->set($headerName, $requestId);
        }

        $this->logSlowRequestIfNeeded($request, $response, $startedAt);

        return $response;
    }

    /**
     * Resolve a safe correlation ID from the request header or generate a UUID.
     */
    protected function resolveRequestId(Request $request, string $headerName): string
    {
        $incoming = $request->header($headerName);

        if (is_string($incoming) && preg_match('/^[A-Za-z0-9._-]{1,128}$/', $incoming) === 1) {
            return $incoming;
        }

        return (string) Str::uuid();
    }

    /**
     * Log a warning when the request duration exceeds the configured threshold.
     */
    protected function logSlowRequestIfNeeded(Request $request, Response $response, int $startedAt): void
    {
        if (! config('monitoring.slow_requests.enabled', true)) {
            return;
        }

        $durationMs = round((hrtime(true) - $startedAt) / 1_000_000, 2);
        $thresholdMs = (int) config('monitoring.slow_requests.threshold_ms', 500);

        if ($durationMs < $thresholdMs) {
            return;
        }

        $channel = config('monitoring.log_channel') ?: config('logging.default');

        Log::channel($channel)->warning('Slow HTTP request detected', [
            'duration_ms' => $durationMs,
            'threshold_ms' => $thresholdMs,
            'status' => $response->getStatusCode(),
            'method' => $request->method(),
            'path' => $request->path(),
            'user_id' => $request->user('api')?->getAuthIdentifier() ?? $request->user()?->getAuthIdentifier(),
        ]);
    }
}
