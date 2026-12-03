<?php

namespace App\Notifications\Concerns;

trait ConfiguresQueuedRetry
{
    public int $tries;

    /** @var int|list<int> */
    public int|array $backoff;

    /**
     * Resolve queued retry attempts and backoff from config/notifications.php.
     */
    protected function configureQueuedRetry(): void
    {
        /** @var array<class-string, array{tries?: int, backoff?: int|list<int>}> $overrides */
        $overrides = config('notifications.notifications', []);
        $override = $overrides[static::class] ?? [];

        $this->tries = (int) ($override['tries'] ?? config('notifications.tries', 3));
        $this->backoff = $override['backoff'] ?? (int) config('notifications.backoff', 1);
    }
}
