<?php

namespace App\Services\Billing;

use App\DTOs\Billing\ConfirmManualPaymentData;
use App\DTOs\Billing\CorrectManualPaymentData;
use App\DTOs\Billing\PaymentConfirmationResult;
use App\DTOs\Billing\PaymentCorrectionResult;
use App\DTOs\Billing\RecordPaymentFailureData;
use App\DTOs\Billing\RevisePeriodAgreementData;
use App\Enums\Auth\UserRole;
use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionEventType;
use App\Enums\Billing\SubscriptionNoticeType;
use App\Enums\Billing\SubscriptionPaymentStatus;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentCorrection;
use App\Models\SubscriptionPaymentFailure;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Settings\BusinessSettings;
use App\Support\BillingMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionBillingService
{
    public function __construct(
        protected BusinessSettings $businessSettings,
        protected SubscriptionCalendarService $calendarService,
        protected SubscriptionQuotaService $quotaService,
        protected SubscriptionSnapshotResolver $snapshotResolver,
        protected SubscriptionNoticeDispatcher $noticeDispatcher,
        protected SubscriptionLifecycleService $lifecycleService,
    ) {}

    /**
     * Update the individually negotiated Enterprise monthly price for future uncommitted periods.
     *
     * @throws BusinessException
     */
    public function updateEnterprisePrice(User $superAdmin, BillingAccount $account, int $pricePiasters): BillingAccount
    {
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $pricePiasters, $now): BillingAccount {
            $locked = $this->lockBillingAccount($account->id);
            $previousPrice = $locked->negotiated_enterprise_price_piasters;

            $locked->update([
                'negotiated_enterprise_price_piasters' => $pricePiasters,
                'updated_at' => $now,
            ]);

            $this->recordEvent(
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
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $targetTier, $now): BillingAccount {
            $locked = $this->lockBillingAccount($account->id);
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

            $this->recordEvent(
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
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $targetTier, $now): BillingAccount {
            $locked = $this->lockBillingAccount($account->id);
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

            $this->assertTargetTierHasPrice($locked, $targetTier, 'tier');
            $this->quotaService->assertEligible($locked, $targetTier, 'tier');

            $locked->update([
                'scheduled_tier' => $targetTier,
                'scheduled_tier_requested_by_user_id' => $superAdmin->id,
                'scheduled_tier_requested_at' => $now,
                'updated_at' => $now,
            ]);

            $this->recordEvent(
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
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $now): BillingAccount {
            $locked = $this->lockBillingAccount($account->id);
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

            $this->recordEvent(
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
     * Atomically confirm an externally verified full-amount manual EGP payment.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    public function confirmManualPayment(
        User $superAdmin,
        BillingAccount $account,
        ConfirmManualPaymentData $data,
    ): PaymentConfirmationResult {
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        if ($data->paidAtUtc->gt($now)) {
            throw ValidationException::withMessages([
                'paid_at' => [__('billing.paid_at_in_future')],
            ]);
        }

        return DB::transaction(function () use ($superAdmin, $account, $data, $now): PaymentConfirmationResult {
            $locked = $this->lockBillingAccount($account->id);

            /** @var SubscriptionPayment|null $existingPayment */
            $existingPayment = SubscriptionPayment::query()
                ->where('external_reference', $data->externalReference)
                ->lockForUpdate()
                ->first();

            if ($existingPayment !== null) {
                return $this->handleExistingPaymentReference($locked, $existingPayment, $data, $now);
            }

            $snapshotBefore = $this->snapshotResolver->resolve($locked, $now);
            $wasRestricted = $snapshotBefore->status === SubscriptionStatus::RESTRICTED;

            [$targetPeriod, $anchorDay, $anchorTime] = $this->resolveOrMaterializeTargetPeriod(
                account: $locked,
                paidAtUtc: $data->paidAtUtc,
                confirmationAtUtc: $now,
                requestedPeriodId: $data->subscriptionPeriodId,
            );

            $this->quotaService->assertEligible($locked, $targetPeriod->tier, 'subscription_period_id');

            if ($data->currency !== $targetPeriod->currency) {
                throw ValidationException::withMessages([
                    'currency' => [__('billing.currency_mismatch', ['expected' => $targetPeriod->currency->value])],
                ]);
            }

            if ($data->amountPiasters !== $targetPeriod->agreed_amount_piasters) {
                throw ValidationException::withMessages([
                    'amount_egp' => [__('billing.amount_mismatch', [
                        'expected' => BillingMoney::formatPiasters($targetPeriod->agreed_amount_piasters, $targetPeriod->currency),
                        'provided' => BillingMoney::formatPiasters($data->amountPiasters, $data->currency),
                    ])],
                ]);
            }

            /** @var SubscriptionPayment $payment */
            $payment = SubscriptionPayment::query()->create([
                'billing_account_id' => $locked->id,
                'subscription_period_id' => $targetPeriod->id,
                'external_reference' => $data->externalReference,
                'amount_piasters' => $data->amountPiasters,
                'currency' => $data->currency,
                'status' => SubscriptionPaymentStatus::CONFIRMED,
                'paid_at' => $data->paidAtUtc,
                'confirmed_at' => $now,
                'confirmed_by_user_id' => $superAdmin->id,
                'notes' => $data->notes,
            ]);

            $targetPeriod->update([
                'status' => SubscriptionPeriodStatus::PAID,
                'paid_at' => $data->paidAtUtc,
                'confirmed_at' => $now,
                'updated_at' => $now,
            ]);

            $locked->unsetRelation('subscriptionPeriods');
            $snapshotAfter = $this->snapshotResolver->resolve($locked, $now);

            $accountUpdate = [
                'billing_anchor_day' => $anchorDay,
                'billing_anchor_time' => $anchorTime,
                'subscription_status' => $snapshotAfter->status,
                'subscription_tier' => $snapshotAfter->effectiveTier,
                'updated_at' => $now,
            ];

            if ($locked->scheduled_tier === $targetPeriod->tier) {
                $accountUpdate['scheduled_tier'] = null;
                $accountUpdate['scheduled_tier_requested_by_user_id'] = null;
                $accountUpdate['scheduled_tier_requested_at'] = null;
            }

            $locked->update($accountUpdate);

            $this->recordEvent(
                account: $locked,
                eventType: SubscriptionEventType::PAYMENT_CONFIRMED,
                actor: $superAdmin,
                effectiveAt: $data->paidAtUtc,
                recordedAt: $now,
                subscriptionPeriodId: $targetPeriod->id,
                fromStatus: $snapshotBefore->status,
                toStatus: $snapshotAfter->status,
                fromTier: $snapshotBefore->effectiveTier,
                toTier: $snapshotAfter->effectiveTier,
                metadata: [
                    'external_reference' => $payment->external_reference,
                    'amount_piasters' => $payment->amount_piasters,
                    'confirmed_at_utc' => $now->toIso8601String(),
                ],
            );

            $restoredAccess = $wasRestricted && $snapshotAfter->status === SubscriptionStatus::ACTIVE;

            if ($restoredAccess) {
                $this->recordEvent(
                    account: $locked,
                    eventType: SubscriptionEventType::RESTORED,
                    actor: $superAdmin,
                    effectiveAt: $now,
                    recordedAt: $now,
                    subscriptionPeriodId: $targetPeriod->id,
                    fromStatus: SubscriptionStatus::RESTRICTED,
                    toStatus: SubscriptionStatus::ACTIVE,
                    fromTier: $snapshotBefore->effectiveTier,
                    toTier: $snapshotAfter->effectiveTier,
                    metadata: ['external_reference' => $payment->external_reference],
                );

                $this->noticeDispatcher->queueNoticeIfNotSent(
                    account: $locked,
                    noticeType: SubscriptionNoticeType::SUBSCRIPTION_RESTORED,
                    deduplicationKey: "subscription_restored:account:{$locked->id}:payment:{$payment->id}",
                    effectiveAtUtc: $now,
                    tier: $snapshotAfter->effectiveTier,
                    deadlineUtc: $targetPeriod->ends_at->utc(),
                    subscriptionPeriodId: $targetPeriod->id,
                    externalReference: $payment->external_reference,
                    queuedAtUtc: $now,
                );
            }

            return new PaymentConfirmationResult(
                payment: $payment->refresh(),
                period: $targetPeriod->refresh(),
                snapshot: $snapshotAfter,
                replayed: false,
                restoredAccess: $restoredAccess,
            );
        });
    }

    /**
     * Record an externally reported billing failure without ever extending snapshotted grace or reversing a paid period.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    public function recordPaymentFailure(
        User $superAdmin,
        BillingAccount $account,
        RecordPaymentFailureData $data,
    ): SubscriptionPaymentFailure {
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $data, $now): SubscriptionPaymentFailure {
            $locked = $this->lockBillingAccount($account->id);
            $period = null;

            if ($data->subscriptionPeriodId !== null) {
                /** @var SubscriptionPeriod|null $period */
                $period = $locked->subscriptionPeriods->firstWhere('id', $data->subscriptionPeriodId);

                if ($period === null) {
                    throw ValidationException::withMessages([
                        'subscription_period_id' => [__('billing.period_not_owned')],
                    ]);
                }
            } else {
                $period = $locked->subscriptionPeriods
                    ->whereIn('status', [SubscriptionPeriodStatus::DUE, SubscriptionPeriodStatus::PAID])
                    ->sortByDesc('id')
                    ->first();
            }

            $snapshot = $this->snapshotResolver->resolve($locked, $now);

            $isStale = $period !== null
                && $period->status === SubscriptionPeriodStatus::PAID
                && $data->failedAtUtc->lte($period->confirmed_at?->utc() ?? $now);

            if (! $isStale && $period === null && $snapshot->latestPaidPeriod !== null && $now->gte($snapshot->latestPaidPeriod->ends_at->utc())) {
                $this->lifecycleService->syncAccount($locked, $now);
                $locked = $this->lockBillingAccount($account->id);
                $period = $locked->subscriptionPeriods
                    ->where('status', SubscriptionPeriodStatus::DUE)
                    ->sortByDesc('id')
                    ->first();
            }

            /** @var SubscriptionPaymentFailure $failure */
            $failure = SubscriptionPaymentFailure::query()->create([
                'billing_account_id' => $locked->id,
                'subscription_period_id' => $period?->id,
                'external_reference' => $data->externalReference,
                'attempted_amount_piasters' => $data->attemptedAmountPiasters,
                'currency' => $data->currency,
                'failed_at' => $data->failedAtUtc,
                'reason' => $data->reason,
                'ignored_as_stale' => $isStale,
                'recorded_by_user_id' => $superAdmin->id,
            ]);

            $this->recordEvent(
                account: $locked,
                eventType: SubscriptionEventType::PAYMENT_FAILED,
                actor: $superAdmin,
                effectiveAt: $data->failedAtUtc,
                recordedAt: $now,
                subscriptionPeriodId: $period?->id,
                fromStatus: $snapshot->status,
                toStatus: $snapshot->status,
                fromTier: $snapshot->effectiveTier,
                toTier: $snapshot->effectiveTier,
                reason: $data->reason,
                metadata: [
                    'external_reference' => $failure->external_reference,
                    'ignored_as_stale' => $isStale,
                ],
            );

            return $failure;
        });
    }

    /**
     * Record an authorized manual payment correction while preserving the original payment and recalculating access against original deadlines.
     *
     * @throws BusinessException
     */
    public function correctPayment(
        User $superAdmin,
        BillingAccount $account,
        SubscriptionPayment $payment,
        CorrectManualPaymentData $data,
    ): PaymentCorrectionResult {
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $payment, $data, $now): PaymentCorrectionResult {
            $locked = $this->lockBillingAccount($account->id);

            /** @var SubscriptionPayment|null $lockedPayment */
            $lockedPayment = SubscriptionPayment::query()
                ->whereKey($payment->id)
                ->where('billing_account_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null) {
                throw new BusinessException(__('billing.payment_not_owned'), HttpStatus::NOT_FOUND);
            }

            /** @var SubscriptionPaymentCorrection|null $existingByReference */
            $existingByReference = SubscriptionPaymentCorrection::query()
                ->where('correction_reference', $data->correctionReference)
                ->lockForUpdate()
                ->first();

            if ($existingByReference !== null) {
                if ((int) $existingByReference->subscription_payment_id === (int) $lockedPayment->id) {
                    $locked->unsetRelation('subscriptionPeriods');
                    $snapshot = $this->snapshotResolver->resolve($locked, $now);

                    return new PaymentCorrectionResult(
                        correction: $existingByReference,
                        payment: $lockedPayment,
                        period: $lockedPayment->subscriptionPeriod()->firstOrFail(),
                        snapshot: $snapshot,
                        replayed: true,
                    );
                }

                throw new BusinessException(__('billing.correction_reference_conflict'), HttpStatus::CONFLICT);
            }

            if ($lockedPayment->status === SubscriptionPaymentStatus::REVERSED) {
                throw new BusinessException(__('billing.payment_already_corrected'), HttpStatus::CONFLICT);
            }

            /** @var SubscriptionPeriod $period */
            $period = SubscriptionPeriod::query()
                ->whereKey($lockedPayment->subscription_period_id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasNewerConfirmedPayment = SubscriptionPayment::query()
                ->where('billing_account_id', $locked->id)
                ->where('status', SubscriptionPaymentStatus::CONFIRMED->value)
                ->where('id', '>', $lockedPayment->id)
                ->exists();

            if ($hasNewerConfirmedPayment) {
                throw new BusinessException(__('billing.reverse_latest_payment_first'), HttpStatus::CONFLICT);
            }

            $snapshotBefore = $this->snapshotResolver->resolve($locked, $now);

            $lockedPayment->update([
                'status' => SubscriptionPaymentStatus::REVERSED,
                'updated_at' => $now,
            ]);

            /** @var SubscriptionPeriod|null $previousPaid */
            $previousPaid = $locked->subscriptionPeriods
                ->where('status', SubscriptionPeriodStatus::PAID)
                ->where('id', '!=', $period->id)
                ->sortBy([
                    ['starts_at', 'asc'],
                    ['id', 'asc'],
                ])
                ->last();

            $isOriginalUnpaidRenewal = $previousPaid !== null
                && $period->starts_at->utc()->equalTo($previousPaid->ends_at->utc());

            if ($isOriginalUnpaidRenewal) {
                $graceStartsAt = $period->grace_starts_at?->utc() ?? $period->starts_at->utc();
                $graceEndsAt = $period->grace_ends_at?->utc()
                    ?? $graceStartsAt->addHours($this->businessSettings->subscription_grace_duration_hours);

                $period->update([
                    'status' => SubscriptionPeriodStatus::DUE,
                    'paid_at' => null,
                    'confirmed_at' => null,
                    'grace_starts_at' => $now->gte($graceStartsAt) ? $graceStartsAt : null,
                    'grace_ends_at' => $now->gte($graceStartsAt) ? $graceEndsAt : null,
                    'updated_at' => $now,
                ]);
            } else {
                $period->update([
                    'status' => SubscriptionPeriodStatus::VOIDED,
                    'paid_at' => null,
                    'confirmed_at' => null,
                    'updated_at' => $now,
                ]);
            }

            $locked->unsetRelation('subscriptionPeriods');
            $snapshotAfter = $this->snapshotResolver->resolve($locked, $now);

            $anchor = $previousPaid !== null
                ? $this->calendarService->extractAnchor($previousPaid->starts_at->utc())
                : ['day' => null, 'time' => null];

            $locked->update([
                'billing_anchor_day' => $anchor['day'],
                'billing_anchor_time' => $anchor['time'],
                'subscription_status' => $snapshotAfter->status,
                'subscription_tier' => $snapshotAfter->effectiveTier,
                'updated_at' => $now,
            ]);

            /** @var SubscriptionPaymentCorrection $correction */
            $correction = SubscriptionPaymentCorrection::query()->create([
                'billing_account_id' => $locked->id,
                'subscription_payment_id' => $lockedPayment->id,
                'subscription_period_id' => $period->id,
                'correction_reference' => $data->correctionReference,
                'reason' => $data->reason,
                'corrected_by_user_id' => $superAdmin->id,
                'corrected_at' => $now,
                'resulting_status' => $snapshotAfter->status,
                'resulting_tier' => $snapshotAfter->effectiveTier,
            ]);

            $this->recordEvent(
                account: $locked,
                eventType: SubscriptionEventType::PAYMENT_CORRECTED,
                actor: $superAdmin,
                effectiveAt: $now,
                recordedAt: $now,
                subscriptionPeriodId: $period->id,
                fromStatus: $snapshotBefore->status,
                toStatus: $snapshotAfter->status,
                fromTier: $snapshotBefore->effectiveTier,
                toTier: $snapshotAfter->effectiveTier,
                reason: $data->reason,
                metadata: [
                    'payment_id' => $lockedPayment->id,
                    'external_reference' => $lockedPayment->external_reference,
                    'correction_reference' => $correction->correction_reference,
                ],
            );

            return new PaymentCorrectionResult(
                correction: $correction->refresh(),
                payment: $lockedPayment->refresh(),
                period: $period->refresh(),
                snapshot: $snapshotAfter,
                replayed: false,
            );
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
        $this->assertSuperAdmin($superAdmin);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $period, $data, $now): SubscriptionPeriod {
            $locked = $this->lockBillingAccount($account->id);

            /** @var SubscriptionPeriod|null $lockedPeriod */
            $lockedPeriod = SubscriptionPeriod::query()
                ->whereKey($period->id)
                ->where('billing_account_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPeriod === null) {
                throw new BusinessException(__('billing.period_not_owned'), HttpStatus::NOT_FOUND);
            }

            $this->assertTargetTierHasPrice($locked, $data->targetTier, 'tier');
            $this->quotaService->assertEligible($locked, $data->targetTier, 'tier');
            $targetAmount = $this->resolvePricePiasters($locked, $data->targetTier);
            $nextSequence = ((int) $locked->subscriptionPeriods->max('sequence_number')) + 1;

            if ($lockedPeriod->status === SubscriptionPeriodStatus::DUE) {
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

                $this->recordEvent(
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

            if (
                $lockedPeriod->status !== SubscriptionPeriodStatus::PAID
                || ! $lockedPeriod->is_prepaid_trial_term
                || $now->gte($lockedPeriod->starts_at->utc())
            ) {
                throw new BusinessException(__('billing.period_revision_not_allowed'), HttpStatus::CONFLICT);
            }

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

            $this->recordEvent(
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
        });
    }

    /**
     * Lock the billing account and eager-load related periods and gyms for consistent calculations.
     */
    protected function lockBillingAccount(int $accountId): BillingAccount
    {
        return BillingAccount::query()
            ->with(['billingContact', 'gyms', 'subscriptionPeriods'])
            ->whereKey($accountId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Assert that the acting user holds the SuperAdmin role.
     *
     * @throws BusinessException
     */
    protected function assertSuperAdmin(User $user): void
    {
        if ($user->role !== UserRole::SUPER_ADMIN) {
            throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
        }
    }

    /**
     * Handle idempotent replay or conflict when an external payment reference already exists.
     *
     * @throws BusinessException
     */
    protected function handleExistingPaymentReference(
        BillingAccount $locked,
        SubscriptionPayment $existing,
        ConfirmManualPaymentData $data,
        CarbonImmutable $now,
    ): PaymentConfirmationResult {
        $matches = (int) $existing->billing_account_id === (int) $locked->id
            && $existing->status === SubscriptionPaymentStatus::CONFIRMED
            && $existing->amount_piasters === $data->amountPiasters
            && $existing->currency === $data->currency
            && $existing->paid_at->utc()->equalTo($data->paidAtUtc)
            && ($data->subscriptionPeriodId === null || (int) $existing->subscription_period_id === $data->subscriptionPeriodId);

        if (! $matches) {
            throw new BusinessException(__('billing.external_reference_conflict'), HttpStatus::CONFLICT);
        }

        $period = SubscriptionPeriod::query()->findOrFail($existing->subscription_period_id);
        $snapshot = $this->snapshotResolver->resolve($locked, $now);

        return new PaymentConfirmationResult(
            payment: $existing,
            period: $period,
            snapshot: $snapshot,
            replayed: true,
            restoredAccess: false,
        );
    }

    /**
     * Determine or create the target subscription period selected by the verified external payment timestamp.
     *
     * @return array{0: SubscriptionPeriod, 1: int, 2: string}
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    protected function resolveOrMaterializeTargetPeriod(
        BillingAccount $account,
        CarbonImmutable $paidAtUtc,
        CarbonImmutable $confirmationAtUtc,
        ?int $requestedPeriodId,
    ): array {
        $paidPeriods = $account->subscriptionPeriods
            ->where('status', SubscriptionPeriodStatus::PAID)
            ->sortBy([
                ['starts_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $nextSequence = ((int) $account->subscriptionPeriods->max('sequence_number')) + 1;

        if ($paidPeriods->isEmpty()) {
            $trialEnds = $account->trial_ends_at->utc();
            $isPrepaidTrial = $paidAtUtc->lt($trialEnds);
            $periodStarts = $isPrepaidTrial ? $trialEnds : $paidAtUtc;
            $anchor = $this->calendarService->extractAnchor($periodStarts);
            $periodEnds = $this->calendarService->nextMonthlyDeadline($periodStarts, $anchor['day'], $anchor['time']);

            $period = $this->findOrCreateTargetedDuePeriod(
                account: $account,
                requestedPeriodId: $requestedPeriodId,
                expectedStartsAt: $periodStarts,
                expectedEndsAt: $periodEnds,
                tier: $account->subscription_tier,
                nextSequence: $nextSequence,
                isPrepaidTrialTerm: $isPrepaidTrial,
                graceStartsAt: null,
                graceEndsAt: null,
            );

            return [$period, $anchor['day'], $anchor['time']];
        }

        /** @var SubscriptionPeriod $latestPaid */
        $latestPaid = $paidPeriods->last();

        if ($paidAtUtc->lt($latestPaid->starts_at->utc())) {
            throw ValidationException::withMessages([
                'paid_at' => [__('billing.paid_at_before_latest_period')],
            ]);
        }

        $anchorDay = $account->billing_anchor_day ?? $this->calendarService->extractAnchor($latestPaid->starts_at->utc())['day'];
        $anchorTime = $account->billing_anchor_time ?? $this->calendarService->extractAnchor($latestPaid->starts_at->utc())['time'];

        $renewalStarts = $latestPaid->ends_at->utc();
        $renewalEnds = $this->calendarService->nextMonthlyDeadline($renewalStarts, $anchorDay, $anchorTime);

        if ($paidAtUtc->lt($renewalEnds)) {
            $proposedTier = $account->scheduled_tier ?? $latestPaid->tier;
            $inGrace = $paidAtUtc->gte($renewalStarts) || $confirmationAtUtc->gte($renewalStarts);
            $graceStarts = $inGrace ? $renewalStarts : null;
            $graceEnds = $inGrace ? $renewalStarts->addHours($this->businessSettings->subscription_grace_duration_hours) : null;

            $period = $this->findOrCreateTargetedDuePeriod(
                account: $account,
                requestedPeriodId: $requestedPeriodId,
                expectedStartsAt: $renewalStarts,
                expectedEndsAt: $renewalEnds,
                tier: $proposedTier,
                nextSequence: $nextSequence,
                isPrepaidTrialTerm: false,
                graceStartsAt: $graceStarts,
                graceEndsAt: $graceEnds,
            );

            return [$period, $anchorDay, $anchorTime];
        }

        // Paid at or after the end of the entire unpaid term -> supersede any stale DUE periods and start a fresh anchor.
        SubscriptionPeriod::query()
            ->where('billing_account_id', $account->id)
            ->where('status', SubscriptionPeriodStatus::DUE->value)
            ->update([
                'status' => SubscriptionPeriodStatus::SUPERSEDED->value,
                'updated_at' => $confirmationAtUtc,
            ]);

        $freshAnchor = $this->calendarService->extractAnchor($paidAtUtc);
        $freshEnds = $this->calendarService->nextMonthlyDeadline($paidAtUtc, $freshAnchor['day'], $freshAnchor['time']);
        $freshTier = $account->scheduled_tier ?? $latestPaid->tier;

        if ($requestedPeriodId !== null) {
            /** @var SubscriptionPeriod|null $requested */
            $requested = $account->subscriptionPeriods->firstWhere('id', $requestedPeriodId);

            if ($requested === null || $requested->status !== SubscriptionPeriodStatus::DUE || ! $requested->starts_at->utc()->equalTo($paidAtUtc)) {
                throw ValidationException::withMessages([
                    'subscription_period_id' => [__('billing.period_mismatch_for_paid_at')],
                ]);
            }

            return [$requested, $freshAnchor['day'], $freshAnchor['time']];
        }

        $this->assertTargetTierHasPrice($account, $freshTier, 'tier');
        $agreedAmount = $this->resolvePricePiasters($account, $freshTier);

        /** @var SubscriptionPeriod $freshPeriod */
        $freshPeriod = SubscriptionPeriod::query()->create([
            'billing_account_id' => $account->id,
            'sequence_number' => $nextSequence,
            'tier' => $freshTier,
            'agreed_amount_piasters' => $agreedAmount,
            'currency' => BillingCurrency::EGP,
            'status' => SubscriptionPeriodStatus::DUE,
            'starts_at' => $paidAtUtc,
            'ends_at' => $freshEnds,
            'is_prepaid_trial_term' => false,
        ]);

        return [$freshPeriod, $freshAnchor['day'], $freshAnchor['time']];
    }

    /**
     * Reuse an existing DUE period matching the resolved dates or create one using current pricing.
     *
     * @throws ValidationException
     */
    protected function findOrCreateTargetedDuePeriod(
        BillingAccount $account,
        ?int $requestedPeriodId,
        CarbonImmutable $expectedStartsAt,
        CarbonImmutable $expectedEndsAt,
        SubscriptionTier $tier,
        int $nextSequence,
        bool $isPrepaidTrialTerm,
        ?CarbonImmutable $graceStartsAt,
        ?CarbonImmutable $graceEndsAt,
    ): SubscriptionPeriod {
        /** @var SubscriptionPeriod|null $existingDue */
        $existingDue = $account->subscriptionPeriods
            ->where('status', SubscriptionPeriodStatus::DUE)
            ->first(fn (SubscriptionPeriod $period): bool => $period->starts_at->utc()->equalTo($expectedStartsAt));

        if ($requestedPeriodId !== null) {
            /** @var SubscriptionPeriod|null $requested */
            $requested = $account->subscriptionPeriods->firstWhere('id', $requestedPeriodId);

            if (
                $requested === null
                || $requested->status !== SubscriptionPeriodStatus::DUE
                || ($existingDue !== null && (int) $requested->id !== (int) $existingDue->id)
                || ! $requested->starts_at->utc()->equalTo($expectedStartsAt)
            ) {
                throw ValidationException::withMessages([
                    'subscription_period_id' => [__('billing.period_mismatch_for_paid_at')],
                ]);
            }

            return $requested;
        }

        if ($existingDue !== null) {
            return $existingDue;
        }

        $this->assertTargetTierHasPrice($account, $tier, 'tier');
        $agreedAmount = $this->resolvePricePiasters($account, $tier);

        return SubscriptionPeriod::query()->create([
            'billing_account_id' => $account->id,
            'sequence_number' => $nextSequence,
            'tier' => $tier,
            'agreed_amount_piasters' => $agreedAmount,
            'currency' => BillingCurrency::EGP,
            'status' => SubscriptionPeriodStatus::DUE,
            'starts_at' => $expectedStartsAt,
            'ends_at' => $expectedEndsAt,
            'grace_starts_at' => $graceStartsAt,
            'grace_ends_at' => $graceEndsAt,
            'is_prepaid_trial_term' => $isPrepaidTrialTerm,
        ]);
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
     * Ensure an agreed price exists before creating or scheduling a paid period for the target tier.
     *
     * @throws ValidationException
     */
    protected function assertTargetTierHasPrice(BillingAccount $account, SubscriptionTier $tier, string $errorField): void
    {
        if ($tier === SubscriptionTier::ENTERPRISE && $account->negotiated_enterprise_price_piasters === null) {
            throw ValidationException::withMessages([
                $errorField => [__('billing.enterprise_price_required')],
            ]);
        }
    }

    /**
     * Resolve the current agreed EGP price in piasters for the given tier on this account.
     */
    protected function resolvePricePiasters(BillingAccount $account, SubscriptionTier $tier): int
    {
        if ($tier === SubscriptionTier::ENTERPRISE) {
            return (int) $account->negotiated_enterprise_price_piasters;
        }

        return (int) $this->businessSettings->monthlyPricePiastersFor($tier);
    }

    /**
     * Persist a subscription audit event inside the current transaction.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    protected function recordEvent(
        BillingAccount $account,
        SubscriptionEventType $eventType,
        ?User $actor,
        CarbonImmutable $effectiveAt,
        CarbonImmutable $recordedAt,
        ?int $subscriptionPeriodId = null,
        ?SubscriptionStatus $fromStatus = null,
        ?SubscriptionStatus $toStatus = null,
        ?SubscriptionTier $fromTier = null,
        ?SubscriptionTier $toTier = null,
        ?string $reason = null,
        ?array $metadata = null,
    ): void {
        SubscriptionEvent::query()->create([
            'billing_account_id' => $account->id,
            'subscription_period_id' => $subscriptionPeriodId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'from_tier' => $fromTier,
            'to_tier' => $toTier,
            'actor_user_id' => $actor?->id,
            'effective_at' => $effectiveAt,
            'recorded_at' => $recordedAt,
            'reason' => $reason,
            'metadata' => $metadata,
        ]);
    }
}
