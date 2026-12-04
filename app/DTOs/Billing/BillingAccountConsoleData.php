<?php

namespace App\DTOs\Billing;

use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;

final readonly class BillingAccountConsoleData
{
    /**
     * @param  array<string, TierQuotaEvaluation>  $tierEvaluations
     * @param  list<SubscriptionTier>  $tiers
     */
    public function __construct(
        public BillingAccount $billingAccount,
        public SubscriptionSnapshot $snapshot,
        public array $tierEvaluations,
        public array $tiers,
    ) {}
}
