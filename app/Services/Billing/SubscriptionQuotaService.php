<?php

namespace App\Services\Billing;

use App\DTOs\Billing\TierQuotaEvaluation;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Settings\BusinessSettings;
use Illuminate\Validation\ValidationException;

class SubscriptionQuotaService
{
    public function __construct(protected BusinessSettings $businessSettings) {}

    /**
     * Count total gym locations under the billing account.
     */
    public function locationCount(BillingAccount $account): int
    {
        return $account->gyms()->count();
    }

    /**
     * Count active trainers consuming slots across the billing account (extended in P4).
     */
    public function activeTrainerCount(BillingAccount $account): int
    {
        return 0;
    }

    /**
     * Count distinct members holding active, unexpired memberships across the billing account (extended in P5/P6).
     */
    public function activeMemberCount(BillingAccount $account): int
    {
        return 0;
    }

    /**
     * Evaluate whether the billing account satisfies every entitlement cap of the target tier.
     */
    public function evaluate(BillingAccount $account, SubscriptionTier $targetTier): TierQuotaEvaluation
    {
        $entitlements = $this->businessSettings->entitlementsFor($targetTier);
        $locations = $this->locationCount($account);
        $trainers = $this->activeTrainerCount($account);
        $activeMembers = $this->activeMemberCount($account);

        $blockingMessages = [];

        if ($entitlements['max_locations'] !== null && $locations > $entitlements['max_locations']) {
            $blockingMessages[] = __('billing.quota_locations_exceeded', [
                'current' => $locations,
                'limit' => $entitlements['max_locations'],
                'tier' => $targetTier->label(),
            ]);
        }

        if ($entitlements['max_trainers'] !== null && $trainers > $entitlements['max_trainers']) {
            $blockingMessages[] = __('billing.quota_trainers_exceeded', [
                'current' => $trainers,
                'limit' => $entitlements['max_trainers'],
                'tier' => $targetTier->label(),
            ]);
        }

        if ($entitlements['max_active_members'] !== null && $activeMembers > $entitlements['max_active_members']) {
            $blockingMessages[] = __('billing.quota_active_members_exceeded', [
                'current' => $activeMembers,
                'limit' => $entitlements['max_active_members'],
                'tier' => $targetTier->label(),
            ]);
        }

        return new TierQuotaEvaluation(
            targetTier: $targetTier,
            eligible: $blockingMessages === [],
            locationCount: $locations,
            maxLocations: $entitlements['max_locations'],
            trainerCount: $trainers,
            maxTrainers: $entitlements['max_trainers'],
            activeMemberCount: $activeMembers,
            maxActiveMembers: $entitlements['max_active_members'],
            blockingMessages: $blockingMessages,
        );
    }

    /**
     * Assert that the billing account satisfies every quota limit for the target tier.
     *
     * @throws ValidationException
     */
    public function assertEligible(BillingAccount $account, SubscriptionTier $targetTier, string $errorField = 'tier'): void
    {
        $evaluation = $this->evaluate($account, $targetTier);

        if (! $evaluation->eligible) {
            throw ValidationException::withMessages([
                $errorField => $evaluation->blockingMessages,
            ]);
        }
    }
}
