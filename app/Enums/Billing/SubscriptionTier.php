<?php

namespace App\Enums\Billing;

enum SubscriptionTier: string
{
    case STARTER = 'starter';
    case GROWTH = 'growth';
    case ENTERPRISE = 'enterprise';

    /**
     * Get the localized display label for the tier.
     */
    public function label(): string
    {
        return __('billing.tiers.'.$this->value);
    }

    /**
     * Get the active member cap for this tier, or null when unlimited.
     */
    public function maxActiveMembers(): ?int
    {
        return match ($this) {
            self::STARTER => 150,
            self::GROWTH => 500,
            self::ENTERPRISE => null,
        };
    }

    /**
     * Get the trainer cap for this tier, or null when unlimited.
     */
    public function maxTrainers(): ?int
    {
        return match ($this) {
            self::STARTER => 3,
            self::GROWTH => 10,
            self::ENTERPRISE => null,
        };
    }

    /**
     * Get the location cap for this tier, or null when multi-branch unlimited.
     */
    public function maxLocations(): ?int
    {
        return match ($this) {
            self::STARTER, self::GROWTH => 1,
            self::ENTERPRISE => null,
        };
    }

    /**
     * Return the PRD §4.5.1 entitlement limits for this tier.
     *
     * @return array{max_active_members: int|null, max_trainers: int|null, max_locations: int|null}
     */
    public function entitlements(): array
    {
        return [
            'max_active_members' => $this->maxActiveMembers(),
            'max_trainers' => $this->maxTrainers(),
            'max_locations' => $this->maxLocations(),
        ];
    }
}
