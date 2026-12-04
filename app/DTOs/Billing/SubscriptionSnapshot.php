<?php

namespace App\DTOs\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\SubscriptionPeriod;
use Carbon\CarbonImmutable;

final readonly class SubscriptionSnapshot
{
    /**
     * @param  array{max_active_members: int|null, max_trainers: int|null, max_locations: int|null}  $entitlements
     * @param  list<string>  $blockingMessages
     */
    public function __construct(
        public SubscriptionStatus $status,
        public SubscriptionTier $effectiveTier,
        public array $entitlements,
        public ?SubscriptionPeriod $activePeriod,
        public ?SubscriptionPeriod $duePeriod,
        public ?SubscriptionPeriod $prepaidPeriod,
        public ?SubscriptionPeriod $latestPaidPeriod,
        public CarbonImmutable $trialStartsAtUtc,
        public CarbonImmutable $trialEndsAtUtc,
        public ?CarbonImmutable $currentPeriodStartsAtUtc,
        public ?CarbonImmutable $currentPeriodEndsAtUtc,
        public ?CarbonImmutable $graceStartsAtUtc,
        public ?CarbonImmutable $graceEndsAtUtc,
        public ?CarbonImmutable $restrictedSinceUtc,
        public ?SubscriptionTier $scheduledTier,
        public bool $activationBlockedByQuota = false,
        public array $blockingMessages = [],
    ) {}

    /**
     * Determine whether operational gym activity is currently restricted.
     */
    public function isRestricted(): bool
    {
        return $this->status === SubscriptionStatus::RESTRICTED;
    }

    /**
     * Resolve the next meaningful UTC deadline for dashboard and notice display.
     */
    public function primaryDeadlineUtc(): ?CarbonImmutable
    {
        return match ($this->status) {
            SubscriptionStatus::TRIALING => $this->trialEndsAtUtc,
            SubscriptionStatus::ACTIVE => $this->currentPeriodEndsAtUtc,
            SubscriptionStatus::GRACE => $this->graceEndsAtUtc,
            SubscriptionStatus::RESTRICTED => $this->restrictedSinceUtc,
        };
    }
}
