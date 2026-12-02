<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Master Rate Limiting Switch
    |--------------------------------------------------------------------------
    |
    | Globally enable or disable API rate limiting. When disabled, all named
    | rate limiters resolve to Limit::none().
    |
    */

    'enabled' => (bool) env('RATE_LIMIT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Rate Limiter Thresholds (Requests per Minute)
    |--------------------------------------------------------------------------
    |
    | Centralized per-minute limits sourced from environment variables.
    | Setting a limiter to 0 or below disables throttling for that tier.
    |
    */

    'limiters' => [
        'api' => (int) env('RATE_LIMIT_API_PER_MINUTE', 60),
        'sensitive' => (int) env('RATE_LIMIT_SENSITIVE_PER_MINUTE', 5),
        'otp_resend' => (int) env('RATE_LIMIT_OTP_RESEND_PER_MINUTE', 3),
        'auth_refresh' => (int) env('RATE_LIMIT_AUTH_REFRESH_PER_MINUTE', 10),
        'health' => (int) env('RATE_LIMIT_HEALTH_PER_MINUTE', 120),
    ],

];
