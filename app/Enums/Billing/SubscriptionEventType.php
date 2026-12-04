<?php

namespace App\Enums\Billing;

enum SubscriptionEventType: string
{
    case TRIAL_TIER_CHANGED = 'trial_tier_changed';
    case ENTERPRISE_PRICE_UPDATED = 'enterprise_price_updated';
    case TIER_CHANGE_SCHEDULED = 'tier_change_scheduled';
    case TIER_CHANGE_CANCELLED = 'tier_change_cancelled';
    case PERIOD_AGREEMENT_REVISED = 'period_agreement_revised';
    case PAYMENT_CONFIRMED = 'payment_confirmed';
    case PAYMENT_FAILED = 'payment_failed';
    case PAYMENT_CORRECTED = 'payment_corrected';
    case ENTERED_GRACE = 'entered_grace';
    case RESTRICTED = 'restricted';
    case RESTORED = 'restored';
    case ACTIVATED = 'activated';

    /**
     * Get the localized display label for the subscription event type.
     */
    public function label(): string
    {
        return __('billing.event_types.'.$this->value);
    }
}
