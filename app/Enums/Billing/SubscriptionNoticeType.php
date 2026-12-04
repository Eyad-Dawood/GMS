<?php

namespace App\Enums\Billing;

enum SubscriptionNoticeType: string
{
    case TRIAL_EXPIRING_3D = 'trial_expiring_3d';
    case TRIAL_EXPIRING_1D = 'trial_expiring_1d';
    case TRIAL_EXPIRED_RESTRICTED = 'trial_expired_restricted';
    case PAID_EXPIRING_3D = 'paid_expiring_3d';
    case PAID_EXPIRING_1D = 'paid_expiring_1d';
    case GRACE_ENTERED = 'grace_entered';
    case SUBSCRIPTION_RESTRICTED = 'subscription_restricted';
    case SUBSCRIPTION_RESTORED = 'subscription_restored';

    /**
     * Get the lead time in hours before expiry for reminder notices, or null for lifecycle events.
     */
    public function offsetHours(): ?int
    {
        return match ($this) {
            self::TRIAL_EXPIRING_3D, self::PAID_EXPIRING_3D => 72,
            self::TRIAL_EXPIRING_1D, self::PAID_EXPIRING_1D => 24,
            default => null,
        };
    }

    /**
     * Get the localized display label for the notice type.
     */
    public function label(): string
    {
        return __('billing.notice_types.'.$this->value);
    }
}
