<?php

namespace App\Queries\Billing;

use App\DTOs\Billing\BillingAccountConsoleData;
use App\DTOs\Billing\TierQuotaEvaluation;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Services\Billing\SubscriptionQuotaService;
use App\Services\Billing\SubscriptionSnapshotResolver;

class BillingAccountConsoleQuery
{
    public function __construct(
        protected SubscriptionSnapshotResolver $snapshotResolver,
        protected SubscriptionQuotaService $quotaService,
    ) {}

    public function forAccount(BillingAccount $billingAccount): BillingAccountConsoleData
    {
        $this->loadRelations($billingAccount);

        return new BillingAccountConsoleData(
            billingAccount: $billingAccount,
            snapshot: $this->snapshotResolver->resolve($billingAccount),
            tierEvaluations: $this->evaluateTiers($billingAccount),
            tiers: SubscriptionTier::cases(),
        );
    }

    private function loadRelations(BillingAccount $billingAccount): void
    {
        $billingAccount->load([
            'billingContact',
            'scheduledTierRequestedBy',
            'gyms.owner',
            'subscriptionPeriods' => fn ($query) => $query->orderByDesc('sequence_number')->orderByDesc('id'),
            'subscriptionPayments' => fn ($query) => $query->with(['confirmedBy', 'correction.correctedBy', 'subscriptionPeriod'])->latest('id'),
            'subscriptionPaymentFailures' => fn ($query) => $query->with(['recordedBy', 'subscriptionPeriod'])->latest('id'),
            'subscriptionPaymentCorrections' => fn ($query) => $query->with(['correctedBy', 'payment'])->latest('id'),
            'subscriptionEvents' => fn ($query) => $query->with('actor')->latest('id'),
            'subscriptionNoticeDeliveries' => fn ($query) => $query->with('recipient')->latest('id'),
        ]);
    }

    /**
     * @return array<string, TierQuotaEvaluation>
     */
    private function evaluateTiers(BillingAccount $billingAccount): array
    {
        $tierEvaluations = [];

        foreach (SubscriptionTier::cases() as $tier) {
            $tierEvaluations[$tier->value] = $this->quotaService->evaluate($billingAccount, $tier);
        }

        return $tierEvaluations;
    }
}
