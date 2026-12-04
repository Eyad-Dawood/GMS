<?php

namespace App\Services\Billing;

use App\DTOs\Billing\RevisePeriodAgreementData;
use App\Enums\Auth\UserRole;
use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionEventType;
use App\Enums\Billing\SubscriptionPaymentStatus;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Settings\BusinessSettings;
use App\Support\BillingMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionAgreementService
{
    public function __construct(
        protected BusinessSettings $businessSettings,
        protected SubscriptionQuotaService $quotaService,
        protected SubscriptionSnapshotResolver $snapshotResolver,
    ) {}

    /**
     * Update the individually negotiated Enterprise monthly price for future uncommitted periods.
     *
     * @throws BusinessException
     */
    public function updateEnterprisePrice(User $superAdmin, BillingAccount $account, int $pricePiasters): BillingAccount
    {
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $pricePiasters, $now): BillingAccount {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);
            $previousPrice = $locked->negotiated_enterprise_price_piasters;

            $locked->update([
                'negotiated_enterprise_price_piasters' => $pricePiasters,
                'updated_at' => $now,
            ]);

            SubscriptionEvent::record(
                account: $locked,
                eventType: SubscriptionEventType::ENTERPRISE_PRICE_UPDATED,
                actor: $superAdmin,
                effectiveAt: $now,
                recordedAt: $now,
                metadata: [
                    'previous_price_piasters' => $previousPrice,
                    'new_price_piasters' => $pricePiasters,
                ],
            );

            return $locked->refresh();
        });
    }

    /**
     * Change the subscription tier during an unpaid trial without altering trial start or end instants.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    public function changeTrialTier(User $superAdmin, BillingAccount $account, SubscriptionTier $targetTier): BillingAccount
    {
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $targetTier, $now): BillingAccount {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);
            $snapshot = $this->snapshotResolver->resolve($locked, $now);

            if ($snapshot->status !== SubscriptionStatus::TRIALING) {
                throw new BusinessException(__('billing.trial_tier_change_unavailable'), HttpStatus::CONFLICT);
            }

            if ($snapshot->prepaidPeriod !== null) {
                throw new BusinessException(__('billing.prepaid_trial_change_requires_revision'), HttpStatus::CONFLICT);
            }

            $this->quotaService->assertEligible($locked, $targetTier, 'tier');

            $previousTier = $locked->subscription_tier;

            $locked->update([
                'subscription_tier' => $targetTier,
                'updated_at' => $now,
            ]);

            SubscriptionEvent::record(
                account: $locked,
                eventType: SubscriptionEventType::TRIAL_TIER_CHANGED,
                actor: $superAdmin,
                effectiveAt: $now,
                recordedAt: $now,
                fromStatus: $snapshot->status,
                toStatus: $snapshot->status,
                fromTier: $previousTier,
                toTier: $targetTier,
            );

            return $locked->refresh();
        });
    }

    /**
     * Schedule a paid tier change to take effect on renewal settlement without proration.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    public function scheduleTierChange(User $superAdmin, BillingAccount $account, SubscriptionTier $targetTier): BillingAccount
    {
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $targetTier, $now): BillingAccount {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);
            $snapshot = $this->snapshotResolver->resolve($locked, $now);

            $hasPaidHistory = $locked->subscriptionPeriods
                ->where('status', SubscriptionPeriodStatus::PAID)
                ->isNotEmpty();

            if (! $hasPaidHistory) {
                throw new BusinessException(__('billing.schedule_requires_paid_term'), HttpStatus::CONFLICT);
            }

            if ($targetTier === $snapshot->effectiveTier) {
                throw ValidationException::withMessages([
                    'tier' => [__('billing.tier_already_active')],
                ]);
            }

            $this->requireAgreedPricePiasters($locked, $targetTier, 'tier');
            $this->quotaService->assertEligible($locked, $targetTier, 'tier');

            $locked->update([
                'scheduled_tier' => $targetTier,
                'scheduled_tier_requested_by_user_id' => $superAdmin->id,
                'scheduled_tier_requested_at' => $now,
                'updated_at' => $now,
            ]);

            SubscriptionEvent::record(
                account: $locked,
                eventType: SubscriptionEventType::TIER_CHANGE_SCHEDULED,
                actor: $superAdmin,
                effectiveAt: $now,
                recordedAt: $now,
                fromStatus: $snapshot->status,
                toStatus: $snapshot->status,
                fromTier: $snapshot->effectiveTier,
                toTier: $targetTier,
            );

            return $locked->refresh();
        });
    }

    /**
     * Cancel a pending scheduled renewal tier change.
     *
     * @throws BusinessException
     */
    public function cancelScheduledTierChange(User $superAdmin, BillingAccount $account): BillingAccount
    {
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $now): BillingAccount {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);
            $previousScheduled = $locked->scheduled_tier;

            if ($previousScheduled === null) {
                return $locked;
            }

            $snapshot = $this->snapshotResolver->resolve($locked, $now);

            $locked->update([
                'scheduled_tier' => null,
                'scheduled_tier_requested_by_user_id' => null,
                'scheduled_tier_requested_at' => null,
                'updated_at' => $now,
            ]);

            SubscriptionEvent::record(
                account: $locked,
                eventType: SubscriptionEventType::TIER_CHANGE_CANCELLED,
                actor: $superAdmin,
                effectiveAt: $now,
                recordedAt: $now,
                fromStatus: $snapshot->status,
                toStatus: $snapshot->status,
                fromTier: $snapshot->effectiveTier,
                toTier: $snapshot->effectiveTier,
                metadata: ['cancelled_scheduled_tier' => $previousScheduled->value],
            );

            return $locked->refresh();
        });
    }

    /**
     * Revise a prepaid trial period agreement with audited matching payment evidence,
     * or resolve an unpaid due period whose scheduled tier became invalid at renewal.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    public function revisePeriodAgreement(
        User $superAdmin,
        BillingAccount $account,
        SubscriptionPeriod $period,
        RevisePeriodAgreementData $data,
    ): SubscriptionPeriod {
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $period, $data, $now): SubscriptionPeriod {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);

            /** @var SubscriptionPeriod|null $lockedPeriod */
            $lockedPeriod = SubscriptionPeriod::query()
                ->whereKey($period->id)
                ->where('billing_account_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPeriod === null) {
                throw new BusinessException(__('billing.period_not_owned'), HttpStatus::NOT_FOUND);
            }

            $targetAmount = $this->requireAgreedPricePiasters($locked, $data->targetTier, 'tier');
            $this->quotaService->assertEligible($locked, $data->targetTier, 'tier');
            $nextSequence = ((int) $locked->subscriptionPeriods->max('sequence_number')) + 1;

            if ($lockedPeriod->status === SubscriptionPeriodStatus::DUE) {
                return $this->resolveDuePeriodAgreement($superAdmin, $locked, $lockedPeriod, $data, $targetAmount, $nextSequence, $now);
            }

            if (
                $lockedPeriod->status !== SubscriptionPeriodStatus::PAID
                || ! $lockedPeriod->is_prepaid_trial_term
                || $now->gte($lockedPeriod->starts_at->utc())
            ) {
                throw new BusinessException(__('billing.period_revision_not_allowed'), HttpStatus::CONFLICT);
            }

            return $this->revisePrepaidTrialAgreement($superAdmin, $locked, $lockedPeriod, $data, $targetAmount, $nextSequence, $now);
        });
    }

    /**
     * Resolve an unpaid due period agreement (such as an invalidated downgrade) while preserving grace deadlines.
     */
    protected function resolveDuePeriodAgreement(
        User $superAdmin,
        BillingAccount $locked,
        SubscriptionPeriod $lockedPeriod,
        RevisePeriodAgreementData $data,
        int $targetAmount,
        int $nextSequence,
        CarbonImmutable $now,
    ): SubscriptionPeriod {
        $lockedPeriod->update([
            'status' => SubscriptionPeriodStatus::SUPERSEDED,
            'updated_at' => $now,
        ]);

        /** @var SubscriptionPeriod $resolvedPeriod */
        $resolvedPeriod = SubscriptionPeriod::query()->create([
            'billing_account_id' => $locked->id,
            'sequence_number' => $nextSequence,
            'tier' => $data->targetTier,
            'agreed_amount_piasters' => $targetAmount,
            'currency' => BillingCurrency::EGP,
            'status' => SubscriptionPeriodStatus::DUE,
            'starts_at' => $lockedPeriod->starts_at->utc(),
            'ends_at' => $lockedPeriod->ends_at->utc(),
            'grace_starts_at' => $lockedPeriod->grace_starts_at?->utc(),
            'grace_ends_at' => $lockedPeriod->grace_ends_at?->utc(),
            'is_prepaid_trial_term' => $lockedPeriod->is_prepaid_trial_term,
            'revised_from_period_id' => $lockedPeriod->id,
        ]);

        $locked->update([
            'scheduled_tier' => null,
            'scheduled_tier_requested_by_user_id' => null,
            'scheduled_tier_requested_at' => null,
            'updated_at' => $now,
        ]);

        $snapshot = $this->snapshotResolver->resolve($locked, $now);

        SubscriptionEvent::record(
            account: $locked,
            eventType: SubscriptionEventType::PERIOD_AGREEMENT_REVISED,
            actor: $superAdmin,
            effectiveAt: $now,
            recordedAt: $now,
            subscriptionPeriodId: $resolvedPeriod->id,
            fromStatus: $snapshot->status,
            toStatus: $snapshot->status,
            fromTier: $lockedPeriod->tier,
            toTier: $resolvedPeriod->tier,
            reason: $data->reason,
            metadata: [
                'revised_from_period_id' => $lockedPeriod->id,
                'previous_amount_piasters' => $lockedPeriod->agreed_amount_piasters,
                'new_amount_piasters' => $resolvedPeriod->agreed_amount_piasters,
            ],
        );

        return $resolvedPeriod;
    }

    /**
     * Supersede an unstarted prepaid trial agreement using audited matching payment evidence.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    protected function revisePrepaidTrialAgreement(
        User $superAdmin,
        BillingAccount $locked,
        SubscriptionPeriod $lockedPeriod,
        RevisePeriodAgreementData $data,
        int $targetAmount,
        int $nextSequence,
        CarbonImmutable $now,
    ): SubscriptionPeriod {
        $this->validatePrepaidRevisionEvidence($data, $targetAmount, $now);

        $lockedPeriod->update([
            'status' => SubscriptionPeriodStatus::SUPERSEDED,
            'updated_at' => $now,
        ]);

        /** @var SubscriptionPeriod $revisedPeriod */
        $revisedPeriod = SubscriptionPeriod::query()->create([
            'billing_account_id' => $locked->id,
            'sequence_number' => $nextSequence,
            'tier' => $data->targetTier,
            'agreed_amount_piasters' => $targetAmount,
            'currency' => BillingCurrency::EGP,
            'status' => SubscriptionPeriodStatus::PAID,
            'starts_at' => $lockedPeriod->starts_at->utc(),
            'ends_at' => $lockedPeriod->ends_at->utc(),
            'is_prepaid_trial_term' => true,
            'paid_at' => $data->paidAtUtc,
            'confirmed_at' => $now,
            'revised_from_period_id' => $lockedPeriod->id,
        ]);

        SubscriptionPayment::query()->create([
            'billing_account_id' => $locked->id,
            'subscription_period_id' => $revisedPeriod->id,
            'external_reference' => $data->externalReference,
            'amount_piasters' => $data->amountPiasters,
            'currency' => $data->currency,
            'status' => SubscriptionPaymentStatus::CONFIRMED,
            'paid_at' => $data->paidAtUtc,
            'confirmed_at' => $now,
            'confirmed_by_user_id' => $superAdmin->id,
            'notes' => $data->reason,
        ]);

        $previousTier = $locked->subscription_tier;

        $locked->update([
            'subscription_tier' => $data->targetTier,
            'updated_at' => $now,
        ]);

        SubscriptionEvent::record(
            account: $locked,
            eventType: SubscriptionEventType::PERIOD_AGREEMENT_REVISED,
            actor: $superAdmin,
            effectiveAt: $now,
            recordedAt: $now,
            subscriptionPeriodId: $revisedPeriod->id,
            fromStatus: SubscriptionStatus::TRIALING,
            toStatus: SubscriptionStatus::TRIALING,
            fromTier: $previousTier,
            toTier: $data->targetTier,
            reason: $data->reason,
            metadata: [
                'revised_from_period_id' => $lockedPeriod->id,
                'external_reference' => $data->externalReference,
                'previous_amount_piasters' => $lockedPeriod->agreed_amount_piasters,
                'new_amount_piasters' => $revisedPeriod->agreed_amount_piasters,
            ],
        );

        return $revisedPeriod;
    }

    /**
     * Validate that matching payment evidence is supplied when revising a prepaid trial agreement.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    protected function validatePrepaidRevisionEvidence(
        RevisePeriodAgreementData $data,
        int $expectedAmountPiasters,
        CarbonImmutable $now,
    ): void {
        if ($data->amountPiasters === null || $data->externalReference === null || $data->paidAtUtc === null) {
            throw ValidationException::withMessages([
                'external_reference' => [__('billing.prepaid_revision_evidence_required')],
            ]);
        }

        if ($data->paidAtUtc->gt($now)) {
            throw ValidationException::withMessages([
                'paid_at' => [__('billing.paid_at_in_future')],
            ]);
        }

        if ($data->amountPiasters !== $expectedAmountPiasters) {
            throw ValidationException::withMessages([
                'amount_egp' => [__('billing.amount_mismatch', [
                    'expected' => BillingMoney::formatPiasters($expectedAmountPiasters, BillingCurrency::EGP),
                    'provided' => BillingMoney::formatPiasters($data->amountPiasters, $data->currency),
                ])],
            ]);
        }

        if (SubscriptionPayment::query()->where('external_reference', $data->externalReference)->lockForUpdate()->exists()) {
            throw new BusinessException(__('billing.external_reference_conflict'), HttpStatus::CONFLICT);
        }
    }

    /**
     * Resolve the agreed EGP price in piasters for the target tier, failing if Enterprise pricing is unset.
     *
     * @throws ValidationException
     */
    protected function requireAgreedPricePiasters(
        BillingAccount $account,
        SubscriptionTier $tier,
        string $errorField,
    ): int {
        $price = $account->agreedPricePiastersFor($tier, $this->businessSettings);

        if ($price === null) {
            throw ValidationException::withMessages([
                $errorField => [__('billing.enterprise_price_required')],
            ]);
        }

        return $price;
    }
}
