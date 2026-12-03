<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queued Notification Retry Attempts
    |--------------------------------------------------------------------------
    |
    | The global default number of delivery attempts for queued notifications
    | when no notification-specific override is defined below.
    |
    */

    'tries' => (int) env('NOTIFICATION_TRIES', 3),

    /*
    |--------------------------------------------------------------------------
    | Default Queued Notification Retry Backoff
    |--------------------------------------------------------------------------
    |
    | The global default delay (in seconds) before retrying a failed queued
    | notification delivery when no notification-specific override is defined.
    |
    */

    'backoff' => (int) env('NOTIFICATION_BACKOFF', 1),

    /*
    |--------------------------------------------------------------------------
    | Notification-Specific Retry Overrides
    |--------------------------------------------------------------------------
    |
    | Optional per-notification retry configuration keyed by the notification's
    | fully qualified class name, e.g.:
    |
    | App\Notifications\Onboarding\OwnerInvitationNotification::class => [
    |     'tries' => 5,
    |     'backoff' => [5, 15, 30],
    | ],
    |
    */

    'notifications' => [
        //
    ],

];
