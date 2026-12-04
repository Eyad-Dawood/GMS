<?php

namespace App\Services\Billing;

use App\DTOs\Billing\ConfirmManualPaymentData;
use App\DTOs\Billing\PaymentConfirmationResult;
use App\DTOs\Billing\RecordPaymentFailureData;
use App\DTOs\Billing\SubscriptionSnapshot;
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
use App\Models\SubscriptionPaymentFailure;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Settings\BusinessSettings;
use App\Support\BillingMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionPaymentService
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
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        if ($data->paidAtUtc->gt($now)) {
            throw ValidationException::withMessages([
                'paid_at' => [__('billing.paid_at_in_future')],
            ]);
        }

        return DB::transaction(function () use ($superAdmin, $account, $data, $now): PaymentConfirmationResult {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);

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
            $this->assertPaymentMatchesPeriod($data, $targetPeriod);

            $payment = $this->settleTargetPeriod($superAdmin, $locked, $targetPeriod, $data, $now);

            $locked->unsetRelation('subscriptionPeriods');
            $snapshotAfter = $this->snapshotResolver->resolve($locked, $now);

            $this->updateAccountAfterSettlement($locked, $targetPeriod, $snapshotAfter, $anchorDay, $anchorTime, $now);
            $this->recordPaymentConfirmedEvent($superAdmin, $locked, $targetPeriod, $payment, $snapshotBefore, $snapshotAfter, $data, $now);

            $restoredAccess = $wasRestricted && $snapshotAfter->status === SubscriptionStatus::ACTIVE;

            if ($restoredAccess) {
                $this->recordRestorationIfAccessReopened($superAdmin, $locked, $targetPeriod, $payment, $snapshotBefore, $snapshotAfter, $now);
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
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $data, $now): SubscriptionPaymentFailure {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);
            $period = $this->resolveFailureTargetPeriod($locked, $data->subscriptionPeriodId);
            $snapshot = $this->snapshotResolver->resolve($locked, $now);

            $isStale = $period !== null
                && $period->status === SubscriptionPeriodStatus::PAID
                && $data->failedAtUtc->lte($period->confirmed_at?->utc() ?? $now);

            if (! $isStale && $period === null && $snapshot->latestPaidPeriod !== null && $now->gte($snapshot->latestPaidPeriod->ends_at->utc())) {
                $this->lifecycleService->syncAccount($locked, $now);
                $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);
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

            SubscriptionEvent::record(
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
     * Validate that the confirmed payment currency and exact piaster amount match the target period agreement.
     *
     * @throws ValidationException
     */
    protected function assertPaymentMatchesPeriod(ConfirmManualPaymentData $data, SubscriptionPeriod $targetPeriod): void
    {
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
    }

    /**
     * Record the confirmed payment row and mark the target subscription period as paid.
     */
    protected function settleTargetPeriod(
        User $superAdmin,
        BillingAccount $locked,
        SubscriptionPeriod $targetPeriod,
        ConfirmManualPaymentData $data,
        CarbonImmutable $now,
    ): SubscriptionPayment {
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

        return $payment;
    }

    /**
     * Update the billing account anchor, effective status/tier, and consume matching scheduled tier changes.
     */
    protected function updateAccountAfterSettlement(
        BillingAccount $locked,
        SubscriptionPeriod $targetPeriod,
        SubscriptionSnapshot $snapshotAfter,
        int $anchorDay,
        string $anchorTime,
        CarbonImmutable $now,
    ): void {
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
    }

    /**
     * Record the payment confirmation audit event.
     */
    protected function recordPaymentConfirmedEvent(
        User $superAdmin,
        BillingAccount $locked,
        SubscriptionPeriod $targetPeriod,
        SubscriptionPayment $payment,
        SubscriptionSnapshot $snapshotBefore,
        SubscriptionSnapshot $snapshotAfter,
        ConfirmManualPaymentData $data,
        CarbonImmutable $now,
    ): void {
        SubscriptionEvent::record(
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
    }

    /**
     * Record the restoration audit event and queue the contact-only restoration notice when access reopens.
     */
    protected function recordRestorationIfAccessReopened(
        User $superAdmin,
        BillingAccount $locked,
        SubscriptionPeriod $targetPeriod,
        SubscriptionPayment $payment,
        SubscriptionSnapshot $snapshotBefore,
        SubscriptionSnapshot $snapshotAfter,
        CarbonImmutable $now,
    ): void {
        SubscriptionEvent::record(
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

    /**
     * Resolve the period associated with a reported payment failure.
     *
     * @throws ValidationException
     */
    protected function resolveFailureTargetPeriod(BillingAccount $locked, ?int $subscriptionPeriodId): ?SubscriptionPeriod
    {
        if ($subscriptionPeriodId === null) {
            return $locked->subscriptionPeriods
                ->whereIn('status', [SubscriptionPeriodStatus::DUE, SubscriptionPeriodStatus::PAID])
                ->sortByDesc('id')
                ->first();
        }

        /** @var SubscriptionPeriod|null $period */
        $period = $locked->subscriptionPeriods->firstWhere('id', $subscriptionPeriodId);

        if ($period === null) {
            throw ValidationException::withMessages([
                'subscription_period_id' => [__('billing.period_not_owned')],
            ]);
        }

        return $period;
    }

    /**
     * Determine or create the target subscription period selected by the verified external payment timestamp.
     *
     * @return array{0: SubscriptionPeriod, 1: int, 2: string}
     *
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
            return $this->resolveInitialPaymentPeriod($account, $paidAtUtc, $requestedPeriodId, $nextSequence);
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
            return $this->resolveRenewalPaymentPeriod(
                $account,
                $latestPaid,
                $paidAtUtc,
                $confirmationAtUtc,
                $requestedPeriodId,
                $renewalStarts,
                $renewalEnds,
                $anchorDay,
                $anchorTime,
                $nextSequence,
            );
        }

        return $this->materializeFreshPostSuspensionPeriod(
            $account,
            $latestPaid,
            $paidAtUtc,
            $confirmationAtUtc,
            $requestedPeriodId,
            $nextSequence,
        );
    }

    /**
     * Resolve or create the first paid period (prepaid after trial end, or starting at post-expiry payment time).
     *
     * @return array{0: SubscriptionPeriod, 1: int, 2: string}
     *
     * @throws ValidationException
     */
    protected function resolveInitialPaymentPeriod(
        BillingAccount $account,
        CarbonImmutable $paidAtUtc,
        ?int $requestedPeriodId,
        int $nextSequence,
    ): array {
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

    /**
     * Resolve or create the renewal period within the current unpaid term, preserving the existing UTC anchor.
     *
     * @return array{0: SubscriptionPeriod, 1: int, 2: string}
     *
     * @throws ValidationException
     */
    protected function resolveRenewalPaymentPeriod(
        BillingAccount $account,
        SubscriptionPeriod $latestPaid,
        CarbonImmutable $paidAtUtc,
        CarbonImmutable $confirmationAtUtc,
        ?int $requestedPeriodId,
        CarbonImmutable $renewalStarts,
        CarbonImmutable $renewalEnds,
        int $anchorDay,
        string $anchorTime,
        int $nextSequence,
    ): array {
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

    /**
     * Supersede stale unpaid periods and start a fresh monthly period anchored at verified payment time.
     *
     * @return array{0: SubscriptionPeriod, 1: int, 2: string}
     *
     * @throws ValidationException
     */
    protected function materializeFreshPostSuspensionPeriod(
        BillingAccount $account,
        SubscriptionPeriod $latestPaid,
        CarbonImmutable $paidAtUtc,
        CarbonImmutable $confirmationAtUtc,
        ?int $requestedPeriodId,
        int $nextSequence,
    ): array {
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

        $agreedAmount = $this->requireAgreedPricePiasters($account, $freshTier, 'tier');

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

        $agreedAmount = $this->requireAgreedPricePiasters($account, $tier, 'tier');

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
