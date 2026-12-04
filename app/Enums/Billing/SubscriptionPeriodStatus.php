<?php

namespace App\Enums\Billing;

enum SubscriptionPeriodStatus: string
{
    case DUE = 'due';
    case PAID = 'paid';
    case SUPERSEDED = 'superseded';
    case VOIDED = 'voided';

    /**
     * Get the localized display label for the period status.
     */
    public function label(): string
    {
        return __('billing.period_statuses.'.$this->value);
    }
}
