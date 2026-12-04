<?php

namespace App\Enums\Billing;

enum SubscriptionStatus: string
{
    case TRIALING = 'trialing';
    case ACTIVE = 'active';
    case GRACE = 'grace';
    case RESTRICTED = 'restricted';

    /**
     * Get the localized display label for the subscription status.
     */
    public function label(): string
    {
        return __('billing.statuses.'.$this->value);
    }
}
