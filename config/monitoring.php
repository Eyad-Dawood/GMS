<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Master Monitoring Switch
    |--------------------------------------------------------------------------
    |
    | Globally enable or disable custom application monitoring (request tracing,
    | slow request/query/command warnings, and lazy-loading detection).
    |
    */

    'enabled' => (bool) env('MONITORING_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Pulse Local Access
    |--------------------------------------------------------------------------
    |
    | When true in the "local" environment, the Pulse dashboard may be viewed
    | without an authenticated super admin user. In all other environments, only
    | users with the super_admin role may access Pulse.
    |
    */

    'pulse_local_public' => (bool) env('MONITORING_PULSE_LOCAL_PUBLIC', false),

    /*
    |--------------------------------------------------------------------------
    | Log Channel
    |--------------------------------------------------------------------------
    |
    | Optional dedicated log channel for monitoring warnings (e.g. "monitoring",
    | "json", "stderr", or "stack"). When null, the default LOG_CHANNEL is used.
    |
    */

    'log_channel' => env('MONITORING_LOG_CHANNEL'),

    /*
    |--------------------------------------------------------------------------
    | Request Tracing & Correlation ID
    |--------------------------------------------------------------------------
    |
    | Assigns or propagates a correlation ID on every HTTP request, attaches
    | request metadata to the shared log context, and returns the ID header.
    |
    */

    'request_tracing' => [
        'enabled' => (bool) env('MONITORING_REQUEST_TRACING_ENABLED', true),
        'header' => env('MONITORING_REQUEST_ID_HEADER', 'X-Request-Id'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Slow HTTP Request Logging
    |--------------------------------------------------------------------------
    |
    | Logs a warning whenever an HTTP request takes longer than the configured
    | threshold in milliseconds.
    |
    */

    'slow_requests' => [
        'enabled' => (bool) env('MONITORING_LOG_SLOW_REQUESTS', true),
        'threshold_ms' => (int) env('MONITORING_SLOW_REQUEST_THRESHOLD_MS', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Slow Database Query Logging
    |--------------------------------------------------------------------------
    |
    | Logs a warning whenever a single SQL query exceeds the configured
    | execution threshold in milliseconds.
    |
    */

    'slow_queries' => [
        'enabled' => (bool) env('MONITORING_LOG_SLOW_QUERIES', true),
        'threshold_ms' => (int) env('MONITORING_SLOW_QUERY_THRESHOLD_MS', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | Slow Console Command Logging
    |--------------------------------------------------------------------------
    |
    | Logs a warning whenever an Artisan command lifecycle exceeds the
    | configured threshold in milliseconds.
    |
    */

    'slow_commands' => [
        'enabled' => (bool) env('MONITORING_LOG_SLOW_COMMANDS', true),
        'threshold_ms' => (int) env('MONITORING_SLOW_COMMAND_THRESHOLD_MS', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Eloquent Lazy Loading Warnings
    |--------------------------------------------------------------------------
    |
    | When enabled, logs a warning whenever an Eloquent model triggers lazy
    | loading (potential N+1 query) without throwing an exception.
    |
    */

    'lazy_loading' => [
        'log_warnings' => (bool) env('MONITORING_LOG_LAZY_LOADING', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Health Check Endpoint
    |--------------------------------------------------------------------------
    |
    | Controls whether the /api/health endpoint is active for uptime probes.
    |
    */

    'health' => [
        'enabled' => (bool) env('MONITORING_HEALTH_ENABLED', true),
    ],

];
