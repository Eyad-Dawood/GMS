<?php

namespace App\Enums\Billing;

enum SubscriptionOperation: string
{
    case AUTHENTICATION_AND_RECOVERY = 'authentication_and_recovery';
    case OWNER_BILLING_STATUS = 'owner_billing_status';
    case SUPER_ADMIN_BILLING_RECOVERY = 'super_admin_billing_recovery';
    case NEW_OPERATIONAL_WORK = 'new_operational_work';
    case CHECKOUT_OPEN_VISIT = 'checkout_open_visit';
    case OFFLINE_SCAN_RECONCILIATION = 'offline_scan_reconciliation';
    case SECURITY_AND_BILLING_COMMUNICATION = 'security_and_billing_communication';
    case OPERATIONAL_COMMUNICATION = 'operational_communication';
    case EXISTING_FINANCIAL_SETTLEMENT = 'existing_financial_settlement';

    /**
     * Determine whether this operation remains allowed while the subscription is restricted.
     */
    public function allowedWhenRestricted(): bool
    {
        return match ($this) {
            self::AUTHENTICATION_AND_RECOVERY,
            self::OWNER_BILLING_STATUS,
            self::SUPER_ADMIN_BILLING_RECOVERY,
            self::CHECKOUT_OPEN_VISIT,
            self::OFFLINE_SCAN_RECONCILIATION,
            self::SECURITY_AND_BILLING_COMMUNICATION,
            self::EXISTING_FINANCIAL_SETTLEMENT => true,
            self::NEW_OPERATIONAL_WORK,
            self::OPERATIONAL_COMMUNICATION => false,
        };
    }
}
