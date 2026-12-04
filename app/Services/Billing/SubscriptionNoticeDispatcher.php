<?php

namespace App\Services\Billing;

use App\DTOs\Billing\SubscriptionSnapshot;
use App\Enums\Billing\SubscriptionNoticeType;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\SubscriptionNoticeDelivery;
use App\Models\User;
use App\Notifications\Billing\SubscriptionLifecycleNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

class SubscriptionNoticeDispatcher
{
    /**
     * Dispatch eligible 3-day/1-day expiry reminders and lifecycle notices for the synchronized account.
     */
    public function dispatchDueNotices(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
    ): int {
        return match ($snapshot->status) {
            SubscriptionStatus::TRIALING => $this->dispatchTrialExpiryReminder($account, $snapshot, $now),
            SubscriptionStatus::ACTIVE => $this->dispatchPaidExpiryReminder($account, $snapshot, $now),
            SubscriptionStatus::GRACE => $this->dispatchGraceNotice($account, $snapshot, $now),
            SubscriptionStatus::RESTRICTED => $this->dispatchRestrictionNotice($account, $snapshot, $now),
        };
    }

    /**
     * Queue a deduplicated lifecycle or reminder notification to the account's designated billing contact.
     */
    public function queueNoticeIfNotSent(
        BillingAccount $account,
        SubscriptionNoticeType $noticeType,
        string $deduplicationKey,
        CarbonImmutable $effectiveAtUtc,
        SubscriptionTier $tier,
        ?CarbonImmutable $deadlineUtc,
        ?int $subscriptionPeriodId = null,
        ?string $externalReference = null,
        ?CarbonImmutable $queuedAtUtc = null,
    ): bool {
        /** @var User|null $contact */
        $contact = $account->billingContact;

        if ($contact === null) {
            return false;
        }

        if (SubscriptionNoticeDelivery::query()->where('deduplication_key', $deduplicationKey)->exists()) {
            return false;
        }

        $queuedAt = ($queuedAtUtc ?? now())->toImmutable()->utc();
        $displayTimezone = $this->resolveDisplayTimezone($account);

        try {
            SubscriptionNoticeDelivery::query()->create([
                'billing_account_id' => $account->id,
                'subscription_period_id' => $subscriptionPeriodId,
                'recipient_user_id' => $contact->id,
                'notice_type' => $noticeType,
                'deduplication_key' => $deduplicationKey,
                'effective_at' => $effectiveAtUtc,
                'queued_at' => $queuedAt,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        $contact->notify(new SubscriptionLifecycleNotification(
            noticeType: $noticeType,
            billingAccountId: $account->id,
            billingAccountName: $account->name,
            tier: $tier,
            deadlineUtc: $deadlineUtc,
            displayTimezone: $displayTimezone,
            externalReference: $externalReference,
        ));

        return true;
    }

    /**
     * Dispatch 3-day or 1-day trial expiration reminders when the trial is not already paid ahead.
     */
    protected function dispatchTrialExpiryReminder(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
    ): int {
        if ($snapshot->prepaidPeriod !== null) {
            return 0;
        }

        $trialEnds = $snapshot->trialEndsAtUtc;

        return $this->dispatchExpiryReminder(
            account: $account,
            snapshot: $snapshot,
            now: $now,
            deadlineUtc: $trialEnds,
            threeDayNotice: SubscriptionNoticeType::TRIAL_EXPIRING_3D,
            oneDayNotice: SubscriptionNoticeType::TRIAL_EXPIRING_1D,
            scopeKey: "trial:{$trialEnds->timestamp}",
        );
    }

    /**
     * Dispatch 3-day or 1-day paid term expiration reminders when the next period is not already settled.
     */
    protected function dispatchPaidExpiryReminder(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
    ): int {
        if ($snapshot->activePeriod === null || $snapshot->prepaidPeriod !== null) {
            return 0;
        }

        $period = $snapshot->activePeriod;

        return $this->dispatchExpiryReminder(
            account: $account,
            snapshot: $snapshot,
            now: $now,
            deadlineUtc: $period->ends_at->utc(),
            threeDayNotice: SubscriptionNoticeType::PAID_EXPIRING_3D,
            oneDayNotice: SubscriptionNoticeType::PAID_EXPIRING_1D,
            scopeKey: "period:{$period->id}",
            subscriptionPeriodId: $period->id,
        );
    }

    /**
     * Evaluate the 3-day and 1-day reminder windows against a deadline and queue the applicable notice once.
     */
    protected function dispatchExpiryReminder(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
        CarbonImmutable $deadlineUtc,
        SubscriptionNoticeType $threeDayNotice,
        SubscriptionNoticeType $oneDayNotice,
        string $scopeKey,
        ?int $subscriptionPeriodId = null,
    ): int {
        $threeDaysBefore = $deadlineUtc->subHours($threeDayNotice->offsetHours());
        $oneDayBefore = $deadlineUtc->subHours($oneDayNotice->offsetHours());

        if ($now->gte($threeDaysBefore) && $now->lt($oneDayBefore)) {
            $noticeType = $threeDayNotice;
            $effectiveAt = $threeDaysBefore;
        } elseif ($now->gte($oneDayBefore) && $now->lt($deadlineUtc)) {
            $noticeType = $oneDayNotice;
            $effectiveAt = $oneDayBefore;
        } else {
            return 0;
        }

        return (int) $this->queueNoticeIfNotSent(
            account: $account,
            noticeType: $noticeType,
            deduplicationKey: "{$noticeType->value}:account:{$account->id}:{$scopeKey}",
            effectiveAtUtc: $effectiveAt,
            tier: $snapshot->effectiveTier,
            deadlineUtc: $deadlineUtc,
            subscriptionPeriodId: $subscriptionPeriodId,
            queuedAtUtc: $now,
        );
    }

    /**
     * Dispatch the overdue grace-entry notice once for the active due period.
     */
    protected function dispatchGraceNotice(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
    ): int {
        if ($snapshot->duePeriod === null || $snapshot->graceEndsAtUtc === null) {
            return 0;
        }

        return (int) $this->queueNoticeIfNotSent(
            account: $account,
            noticeType: SubscriptionNoticeType::GRACE_ENTERED,
            deduplicationKey: "grace_entered:account:{$account->id}:period:{$snapshot->duePeriod->id}",
            effectiveAtUtc: $snapshot->graceStartsAtUtc ?? $now,
            tier: $snapshot->effectiveTier,
            deadlineUtc: $snapshot->graceEndsAtUtc,
            subscriptionPeriodId: $snapshot->duePeriod->id,
            queuedAtUtc: $now,
        );
    }

    /**
     * Dispatch the applicable unpaid-trial or post-grace restriction notice once.
     */
    protected function dispatchRestrictionNotice(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
    ): int {
        if ($snapshot->latestPaidPeriod === null && $snapshot->duePeriod === null) {
            return (int) $this->queueNoticeIfNotSent(
                account: $account,
                noticeType: SubscriptionNoticeType::TRIAL_EXPIRED_RESTRICTED,
                deduplicationKey: "trial_expired_restricted:account:{$account->id}:trial:{$snapshot->trialEndsAtUtc->timestamp}",
                effectiveAtUtc: $snapshot->trialEndsAtUtc,
                tier: $snapshot->effectiveTier,
                deadlineUtc: $snapshot->trialEndsAtUtc,
                queuedAtUtc: $now,
            );
        }

        if ($snapshot->duePeriod !== null && $snapshot->restrictedSinceUtc !== null) {
            return (int) $this->queueNoticeIfNotSent(
                account: $account,
                noticeType: SubscriptionNoticeType::SUBSCRIPTION_RESTRICTED,
                deduplicationKey: "subscription_restricted:account:{$account->id}:period:{$snapshot->duePeriod->id}",
                effectiveAtUtc: $snapshot->restrictedSinceUtc,
                tier: $snapshot->effectiveTier,
                deadlineUtc: $snapshot->restrictedSinceUtc,
                subscriptionPeriodId: $snapshot->duePeriod->id,
                queuedAtUtc: $now,
            );
        }

        return 0;
    }

    /**
     * Resolve the display timezone for contact notifications from the billing contact's gym or first gym.
     */
    protected function resolveDisplayTimezone(BillingAccount $account): string
    {
        $contactGymId = $account->billingContact?->gym_id;

        if ($contactGymId !== null) {
            /** @var Gym|null $contactGym */
            $contactGym = $account->gyms->firstWhere('id', $contactGymId);

            if ($contactGym !== null) {
                return $contactGym->timezone;
            }
        }

        return $account->gyms->sortBy('id')->first()?->timezone ?? 'UTC';
    }
}
