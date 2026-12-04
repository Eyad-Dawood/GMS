<?php

namespace App\Services\Billing;

use App\DTOs\Billing\LifecycleSyncResult;
use App\DTOs\Billing\SubscriptionSnapshot;
use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionEventType;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPeriod;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SubscriptionLifecycleService
{
    public function __construct(
        protected BusinessSettings $businessSettings,
        protected SubscriptionCalendarService $calendarService,
        protected SubscriptionSnapshotResolver $snapshotResolver,
        protected SubscriptionNoticeDispatcher $noticeDispatcher,
    ) {}

    /**
     * Synchronize all billing accounts, recording missed transitions and queueing deduplicated notices.
     */
    public function syncAllAccounts(?CarbonImmutable $at = null): LifecycleSyncResult
    {
        $accountsProcessed = 0;
        $transitionsRecorded = 0;
        $noticesQueued = 0;

        BillingAccount::query()
            ->orderBy('id')
            ->chunkById(100, function (Collection $accounts) use ($at, &$accountsProcessed, &$transitionsRecorded, &$noticesQueued): void {
                foreach ($accounts as $account) {
                    $result = $this->syncAccount($account, $at);
                    $accountsProcessed += $result->accountsProcessed;
                    $transitionsRecorded += $result->transitionsRecorded;
                    $noticesQueued += $result->noticesQueued;
                }
            });

        return new LifecycleSyncResult(
            accountsProcessed: $accountsProcessed,
            transitionsRecorded: $transitionsRecorded,
            noticesQueued: $noticesQueued,
        );
    }

    /**
     * Atomically materialize due renewal periods, persist transition events, and queue contact-only notices.
     */
    public function syncAccount(BillingAccount $account, ?CarbonImmutable $at = null): LifecycleSyncResult
    {
        $now = ($at ?? now())->toImmutable()->utc();

        return DB::transaction(function () use ($account, $now): LifecycleSyncResult {
            $locked = $this->lockAccountForSync($account->id);
            $previousStatus = $locked->subscription_status;
            $previousTier = $locked->subscription_tier;

            $snapshot = $this->resolveSyncedSnapshot($locked, $now);
            $transitions = $this->recordMissedTransitions($locked, $snapshot, $previousStatus, $previousTier, $now);
            $this->persistAccountSnapshot($locked, $snapshot, $now);
            $notices = $this->noticeDispatcher->dispatchDueNotices($locked, $snapshot, $now);

            return new LifecycleSyncResult(
                accountsProcessed: 1,
                transitionsRecorded: $transitions,
                noticesQueued: $notices,
            );
        });
    }

    /**
     * Lock the billing account and eager-load relations required for lifecycle synchronization.
     */
    protected function lockAccountForSync(int $accountId): BillingAccount
    {
        return BillingAccount::query()
            ->with(['billingContact', 'gyms', 'subscriptionPeriods'])
            ->whereKey($accountId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Evaluate the account snapshot after materializing any newly due renewal period.
     */
    protected function resolveSyncedSnapshot(BillingAccount $account, CarbonImmutable $now): SubscriptionSnapshot
    {
        $snapshot = $this->snapshotResolver->resolve($account, $now);
        $duePeriod = $this->ensureDueRenewalPeriodIfEligible($account, $snapshot, $now);

        if ($duePeriod === null) {
            return $snapshot;
        }

        $account->unsetRelation('subscriptionPeriods');

        return $this->snapshotResolver->resolve($account, $now);
    }

    /**
     * Materialize a due renewal period when an active paid term has reached expiry without renewal,
     * snapshotting grace duration once and skipping accumulation once an unpaid term has fully elapsed.
     */
    protected function ensureDueRenewalPeriodIfEligible(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
    ): ?SubscriptionPeriod {
        $latestPaid = $snapshot->latestPaidPeriod;

        if (
            $latestPaid === null
            || $snapshot->activePeriod !== null
            || $now->lt($latestPaid->ends_at->utc())
            || ($latestPaid->confirmed_at !== null && $latestPaid->confirmed_at->utc()->gte($latestPaid->ends_at->utc()))
        ) {
            return null;
        }

        $renewalStartsAt = $latestPaid->ends_at->utc();

        /** @var SubscriptionPeriod|null $existing */
        $existing = $account->subscriptionPeriods
            ->first(fn (SubscriptionPeriod $period): bool => $period->status === SubscriptionPeriodStatus::DUE
                && $period->starts_at->utc()->equalTo($renewalStartsAt));

        if ($existing !== null) {
            return null;
        }

        [$anchorDay, $anchorTime] = $this->resolveAnchorForAccount($account, $latestPaid);
        $renewalEndsAt = $this->calendarService->nextMonthlyDeadline($renewalStartsAt, $anchorDay, $anchorTime);

        if ($now->gte($renewalEndsAt)) {
            return null;
        }

        $proposedTier = $account->scheduled_tier ?? $latestPaid->tier;
        $agreedAmount = $this->resolveRenewalAgreedAmount($account, $proposedTier, $latestPaid);
        $nextSequence = ((int) $account->subscriptionPeriods->max('sequence_number')) + 1;
        $graceEndsAt = $renewalStartsAt->addHours($this->businessSettings->subscription_grace_duration_hours);

        return SubscriptionPeriod::query()->create([
            'billing_account_id' => $account->id,
            'sequence_number' => $nextSequence,
            'tier' => $proposedTier,
            'agreed_amount_piasters' => $agreedAmount,
            'currency' => BillingCurrency::EGP,
            'status' => SubscriptionPeriodStatus::DUE,
            'starts_at' => $renewalStartsAt,
            'ends_at' => $renewalEndsAt,
            'grace_starts_at' => $renewalStartsAt,
            'grace_ends_at' => $graceEndsAt,
            'is_prepaid_trial_term' => false,
        ]);
    }

    /**
     * Record any missed lifecycle transitions with their true UTC effective deadlines.
     */
    protected function recordMissedTransitions(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        SubscriptionStatus $previousStatus,
        SubscriptionTier $previousTier,
        CarbonImmutable $now,
    ): int {
        return match ($snapshot->status) {
            SubscriptionStatus::GRACE => $this->recordGraceEntryTransition($account, $snapshot, $previousTier, $now),
            SubscriptionStatus::RESTRICTED => $this->recordRestrictionCatchUpTransitions($account, $snapshot, $previousTier, $now),
            SubscriptionStatus::ACTIVE => $this->recordActivationTransition($account, $snapshot, $previousStatus, $previousTier, $now),
            SubscriptionStatus::TRIALING => 0,
        };
    }

    /**
     * Record grace entry for an overdue paid renewal if not already recorded.
     */
    protected function recordGraceEntryTransition(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        SubscriptionTier $previousTier,
        CarbonImmutable $now,
    ): int {
        if ($snapshot->graceStartsAtUtc === null) {
            return 0;
        }

        return $this->recordTransitionOnce(
            account: $account,
            periodId: $snapshot->duePeriod?->id,
            eventType: SubscriptionEventType::ENTERED_GRACE,
            fromStatus: SubscriptionStatus::ACTIVE,
            toStatus: SubscriptionStatus::GRACE,
            fromTier: $previousTier,
            toTier: $snapshot->effectiveTier,
            effectiveAt: $snapshot->graceStartsAtUtc,
            recordedAt: $now,
        );
    }

    /**
     * Record missed grace entry (when catching up after grace) and restriction transitions.
     */
    protected function recordRestrictionCatchUpTransitions(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        SubscriptionTier $previousTier,
        CarbonImmutable $now,
    ): int {
        if ($snapshot->restrictedSinceUtc === null) {
            return 0;
        }

        $transitions = 0;

        if ($snapshot->graceStartsAtUtc !== null && $snapshot->duePeriod !== null) {
            $transitions += $this->recordGraceEntryTransition($account, $snapshot, $previousTier, $now);
        }

        $fromStatus = $snapshot->graceStartsAtUtc !== null
            ? SubscriptionStatus::GRACE
            : SubscriptionStatus::TRIALING;

        return $transitions + $this->recordTransitionOnce(
            account: $account,
            periodId: $snapshot->duePeriod?->id,
            eventType: SubscriptionEventType::RESTRICTED,
            fromStatus: $fromStatus,
            toStatus: SubscriptionStatus::RESTRICTED,
            fromTier: $previousTier,
            toTier: $snapshot->effectiveTier,
            effectiveAt: $snapshot->restrictedSinceUtc,
            recordedAt: $now,
        );
    }

    /**
     * Record transition into active paid service when an unactivated period begins.
     */
    protected function recordActivationTransition(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        SubscriptionStatus $previousStatus,
        SubscriptionTier $previousTier,
        CarbonImmutable $now,
    ): int {
        if ($snapshot->activePeriod === null || $previousStatus === SubscriptionStatus::ACTIVE) {
            return 0;
        }

        return $this->recordTransitionOnce(
            account: $account,
            periodId: $snapshot->activePeriod->id,
            eventType: SubscriptionEventType::ACTIVATED,
            fromStatus: $previousStatus,
            toStatus: SubscriptionStatus::ACTIVE,
            fromTier: $previousTier,
            toTier: $snapshot->effectiveTier,
            effectiveAt: $snapshot->activePeriod->starts_at->utc(),
            recordedAt: $now,
        );
    }

    /**
     * Record a transition audit event once per account, event type, period/deadline.
     */
    protected function recordTransitionOnce(
        BillingAccount $account,
        ?int $periodId,
        SubscriptionEventType $eventType,
        SubscriptionStatus $fromStatus,
        SubscriptionStatus $toStatus,
        SubscriptionTier $fromTier,
        SubscriptionTier $toTier,
        CarbonImmutable $effectiveAt,
        CarbonImmutable $recordedAt,
    ): int {
        $exists = SubscriptionEvent::query()
            ->where('billing_account_id', $account->id)
            ->where('event_type', $eventType->value)
            ->where('effective_at', $effectiveAt)
            ->when(
                $periodId !== null,
                fn ($query) => $query->where('subscription_period_id', $periodId)
            )
            ->exists();

        if ($exists) {
            return 0;
        }

        SubscriptionEvent::query()->create([
            'billing_account_id' => $account->id,
            'subscription_period_id' => $periodId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'from_tier' => $fromTier,
            'to_tier' => $toTier,
            'actor_user_id' => null,
            'effective_at' => $effectiveAt,
            'recorded_at' => $recordedAt,
        ]);

        return 1;
    }

    /**
     * Persist updated status and effective tier on the billing account when changed.
     */
    protected function persistAccountSnapshot(
        BillingAccount $account,
        SubscriptionSnapshot $snapshot,
        CarbonImmutable $now,
    ): void {
        if (
            $account->subscription_status === $snapshot->status
            && $account->subscription_tier === $snapshot->effectiveTier
        ) {
            return;
        }

        $account->update([
            'subscription_status' => $snapshot->status,
            'subscription_tier' => $snapshot->effectiveTier,
            'updated_at' => $now,
        ]);
    }

    /**
     * Resolve the billing anchor day and UTC time for the account.
     *
     * @return array{0: int, 1: string}
     */
    protected function resolveAnchorForAccount(BillingAccount $account, SubscriptionPeriod $fallbackPeriod): array
    {
        if ($account->billing_anchor_day !== null && $account->billing_anchor_time !== null) {
            return [$account->billing_anchor_day, $account->billing_anchor_time];
        }

        $anchor = $this->calendarService->extractAnchor($fallbackPeriod->starts_at->utc());

        return [$anchor['day'], $anchor['time']];
    }

    /**
     * Resolve the agreed EGP amount in piasters for a newly materialized renewal period.
     */
    protected function resolveRenewalAgreedAmount(
        BillingAccount $account,
        SubscriptionTier $tier,
        SubscriptionPeriod $latestPaid,
    ): int {
        if ($tier === SubscriptionTier::ENTERPRISE) {
            return $account->negotiated_enterprise_price_piasters ?? $latestPaid->agreed_amount_piasters;
        }

        return (int) $this->businessSettings->monthlyPricePiastersFor($tier);
    }
}
