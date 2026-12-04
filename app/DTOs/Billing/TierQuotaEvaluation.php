<?php

namespace App\DTOs\Billing;

use App\Enums\Billing\SubscriptionTier;

final readonly class TierQuotaEvaluation
{
    /**
     * @param  list<string>  $blockingMessages
     */
    public function __construct(
        public SubscriptionTier $targetTier,
        public bool $eligible,
        public int $locationCount,
        public ?int $maxLocations,
        public int $trainerCount,
        public ?int $maxTrainers,
        public int $activeMemberCount,
        public ?int $maxActiveMembers,
        public array $blockingMessages = [],
    ) {}
}
