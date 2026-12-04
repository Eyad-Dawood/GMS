<?php

namespace App\Services\Billing;

use App\DTOs\Billing\CorrectManualPaymentData;
use App\DTOs\Billing\PaymentCorrectionResult;
use App\DTOs\Billing\SubscriptionSnapshot;
use App\Enums\Auth\UserRole;
use App\Enums\Billing\SubscriptionEventType;
use App\Enums\Billing\SubscriptionPaymentStatus;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentCorrection;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SubscriptionPaymentCorrectionService
{
    public function __construct(
        protected BusinessSettings $businessSettings,
        protected SubscriptionCalendarService $calendarService,
        protected SubscriptionSnapshotResolver $snapshotResolver,
    ) {}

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
        UserRole::assertMatches($superAdmin, UserRole::SUPER_ADMIN);
        $now = now()->toImmutable()->utc();

        return DB::transaction(function () use ($superAdmin, $account, $payment, $data, $now): PaymentCorrectionResult {
            $locked = BillingAccount::lockForUpdateWithBillingRelations($account->id);
            $lockedPayment = $this->lockAccountPayment($locked, $payment);

            $replayed = $this->handleExistingCorrectionReference($locked, $lockedPayment, $data, $now);

            if ($replayed !== null) {
                return $replayed;
            }

            $period = $this->assertPaymentCanBeCorrected($locked, $lockedPayment);
            $snapshotBefore = $this->snapshotResolver->resolve($locked, $now);

            $lockedPayment->update([
                'status' => SubscriptionPaymentStatus::REVERSED,
                'updated_at' => $now,
            ]);

            $previousPaid = $this->revertSettledPeriod($locked, $period, $now);
            $snapshotAfter = $this->recalculateAccountAfterCorrection($locked, $previousPaid, $now);

            $correction = $this->recordCorrectionAndEvent(
                $superAdmin,
                $locked,
                $lockedPayment,
                $period,
                $snapshotBefore,
                $snapshotAfter,
                $data,
                $now,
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
     * Lock the target payment row and verify it belongs to the locked billing account.
     *
     * @throws BusinessException
     */
    protected function lockAccountPayment(BillingAccount $locked, SubscriptionPayment $payment): SubscriptionPayment
    {
        /** @var SubscriptionPayment|null $lockedPayment */
        $lockedPayment = SubscriptionPayment::query()
            ->whereKey($payment->id)
            ->where('billing_account_id', $locked->id)
            ->lockForUpdate()
            ->first();

        if ($lockedPayment === null) {
            throw new BusinessException(__('billing.payment_not_owned'), HttpStatus::NOT_FOUND);
        }

        return $lockedPayment;
    }

    /**
     * Return an idempotent replay when the same correction reference already reversed this payment,
     * or reject cross-payment reference collisions.
     *
     * @throws BusinessException
     */
    protected function handleExistingCorrectionReference(
        BillingAccount $locked,
        SubscriptionPayment $lockedPayment,
        CorrectManualPaymentData $data,
        CarbonImmutable $now,
    ): ?PaymentCorrectionResult {
        /** @var SubscriptionPaymentCorrection|null $existingByReference */
        $existingByReference = SubscriptionPaymentCorrection::query()
            ->where('correction_reference', $data->correctionReference)
            ->lockForUpdate()
            ->first();

        if ($existingByReference === null) {
            return null;
        }

        if ((int) $existingByReference->subscription_payment_id !== (int) $lockedPayment->id) {
            throw new BusinessException(__('billing.correction_reference_conflict'), HttpStatus::CONFLICT);
        }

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

    /**
     * Ensure the payment is currently reversible and no newer confirmed payment follows it on the account.
     *
     * @throws BusinessException
     */
    protected function assertPaymentCanBeCorrected(
        BillingAccount $locked,
        SubscriptionPayment $lockedPayment,
    ): SubscriptionPeriod {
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

        return $period;
    }

    /**
     * Revert the period settled by the reversed payment to DUE (if within original renewal) or VOIDED,
     * returning the preceding confirmed paid period if one exists.
     */
    protected function revertSettledPeriod(
        BillingAccount $locked,
        SubscriptionPeriod $period,
        CarbonImmutable $now,
    ): ?SubscriptionPeriod {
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

            return $previousPaid;
        }

        $period->update([
            'status' => SubscriptionPeriodStatus::VOIDED,
            'paid_at' => null,
            'confirmed_at' => null,
            'updated_at' => $now,
        ]);

        return $previousPaid;
    }

    /**
     * Recalculate live subscription status, effective tier, and billing anchor after period reversion.
     */
    protected function recalculateAccountAfterCorrection(
        BillingAccount $locked,
        ?SubscriptionPeriod $previousPaid,
        CarbonImmutable $now,
    ): SubscriptionSnapshot {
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

        return $snapshotAfter;
    }

    /**
     * Persist the correction audit record and corresponding subscription audit event.
     */
    protected function recordCorrectionAndEvent(
        User $superAdmin,
        BillingAccount $locked,
        SubscriptionPayment $lockedPayment,
        SubscriptionPeriod $period,
        SubscriptionSnapshot $snapshotBefore,
        SubscriptionSnapshot $snapshotAfter,
        CorrectManualPaymentData $data,
        CarbonImmutable $now,
    ): SubscriptionPaymentCorrection {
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

        SubscriptionEvent::record(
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

        return $correction;
    }
}
