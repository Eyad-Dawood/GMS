<?php

namespace App\DTOs\Billing;

final readonly class LifecycleSyncResult
{
    public function __construct(
        public int $accountsProcessed,
        public int $transitionsRecorded,
        public int $noticesQueued,
    ) {}
}
