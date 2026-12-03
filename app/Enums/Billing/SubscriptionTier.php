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
}
