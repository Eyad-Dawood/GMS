<?php

namespace App\Settings;

use App\Enums\Billing\SubscriptionTier;
use Spatie\LaravelSettings\Settings;

class BusinessSettings extends Settings
{
    public int $owner_invitation_expiry_hours;

    public int $gym_trial_duration_hours;

    public ?int $starter_max_active_members;

    public ?int $starter_max_trainers;

    public ?int $starter_max_locations;

    public ?int $growth_max_active_members;

    public ?int $growth_max_trainers;

    public ?int $growth_max_locations;

    public ?int $enterprise_max_active_members;

    public ?int $enterprise_max_trainers;

    public ?int $enterprise_max_locations;

    public int $starter_monthly_price_piasters;

    public int $growth_monthly_price_piasters;

    public int $subscription_grace_duration_hours;

    public static function group(): string
    {
        return 'business';
    }

    /**
     * Get the active member cap for the given tier, or null when unlimited.
     */
    public function maxActiveMembersFor(SubscriptionTier $tier): ?int
    {
        return match ($tier) {
            SubscriptionTier::STARTER => $this->starter_max_active_members,
            SubscriptionTier::GROWTH => $this->growth_max_active_members,
            SubscriptionTier::ENTERPRISE => $this->enterprise_max_active_members,
        };
    }

    /**
     * Get the trainer cap for the given tier, or null when unlimited.
     */
    public function maxTrainersFor(SubscriptionTier $tier): ?int
    {
        return match ($tier) {
            SubscriptionTier::STARTER => $this->starter_max_trainers,
            SubscriptionTier::GROWTH => $this->growth_max_trainers,
            SubscriptionTier::ENTERPRISE => $this->enterprise_max_trainers,
        };
    }

    /**
     * Get the location cap for the given tier, or null when multi-branch unlimited.
     */
    public function maxLocationsFor(SubscriptionTier $tier): ?int
    {
        return match ($tier) {
            SubscriptionTier::STARTER => $this->starter_max_locations,
            SubscriptionTier::GROWTH => $this->growth_max_locations,
            SubscriptionTier::ENTERPRISE => $this->enterprise_max_locations,
        };
    }

    /**
     * Return the configured entitlement limits for the given subscription tier.
     *
     * @return array{max_active_members: int|null, max_trainers: int|null, max_locations: int|null}
     */
    public function entitlementsFor(SubscriptionTier $tier): array
    {
        return [
            'max_active_members' => $this->maxActiveMembersFor($tier),
            'max_trainers' => $this->maxTrainersFor($tier),
            'max_locations' => $this->maxLocationsFor($tier),
        ];
    }

    /**
     * Get the configured default monthly price in piasters for Starter/Growth, or null for Enterprise.
     */
    public function monthlyPricePiastersFor(SubscriptionTier $tier): ?int
    {
        return match ($tier) {
            SubscriptionTier::STARTER => $this->starter_monthly_price_piasters,
            SubscriptionTier::GROWTH => $this->growth_monthly_price_piasters,
            SubscriptionTier::ENTERPRISE => null,
        };
    }
}
