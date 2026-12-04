<?php

namespace App\Enums\Billing;

enum SubscriptionPaymentStatus: string
{
    case CONFIRMED = 'confirmed';
    case REVERSED = 'reversed';

    /**
     * Get the localized display label for the payment status.
     */
    public function label(): string
    {
        return __('billing.payment_statuses.'.$this->value);
    }
}
