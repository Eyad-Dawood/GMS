<?php

namespace App\Services\Billing;

use App\DTOs\Billing\LifecycleSyncResult;
use App\DTOs\Billing\SubscriptionSnapshot;
use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionEventType;
use App\Enums\Billing\SubscriptionNoticeType;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionNoticeDelivery;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Notifications\Billing\SubscriptionLifecycleNotification;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SubscriptionLifecycleService
{
    public function __construct(
        protected BusinessSettings $businessSettings,
        protected SubscriptionCalendarService $calendarService,
        protected SubscriptionQuotaService $quotaService,
    ) {}

    /**
     * Evaluate the live subscription state and effective tier at the given UTC instant without requiring scheduler catch-up.
     */
    public function snapshot(BillingAccount $account, ?CarbonImmutable $at = null): SubscriptionSnapshot
    {
        $now = ($at ?? now())->toImmutable()->utc();
        $account->loadMissing('subscriptionPeriods');

        /** @var Collection<int, SubscriptionPeriod> $periods */
        $periods = $account->subscriptionPeriods;
        $paidPeriods = $this->resolvePaidPeriods($periods);
        $duePeriod = $this->resolveDuePeriod($periods);
        $trialEnds = $account->trial_ends_at->utc();

        if ($paidPeriods->isEmpty()) {
            return $now->lt($trialEnds)
                ? $this->buildTrialSnapshot($account, $duePeriod)
                : $this->buildRestrictedSnapshot($account, $account->subscription_tier, $trialEnds, $duePeriod);
        }

        $activePeriod = $this->resolveActivePeriod($paidPeriods, $now);

        if ($activePeriod !== null) {
            $quotaEval = $this->quotaService->evaluate($account, $activePeriod->tier);

            if (! $quotaEval->eligible) {
                return $this->buildRestrictedSnapshot(
                    account: $account,
                    effectiveTier: $account->subscription_tier,
                    restrictedSinceUtc: $activePeriod->starts_at->utc(),
                    duePeriod: $duePeriod,
                    prepaidPeriod: $activePeriod,
                    latestPaidPeriod: $activePeriod,
                    activationBlockedByQuota: true,
                    blockingMessages: $quotaEval->blockingMessages,
                );
            }

            $nextPrepaid = $this->resolveNextPrepaidPeriod($paidPeriods, $activePeriod);

            return $this->buildActiveSnapshot($account, $activePeriod, $duePeriod, $nextPrepaid);
        }

        if ($now->lt($trialEnds)) {
            $prepaidTrialTerm = $paidPeriods->first(
                fn (SubscriptionPeriod $period): bool => $period->starts_at->utc()->gte($trialEnds)
            );

            return $this->buildTrialSnapshot($account, $duePeriod, $prepaidTrialTerm);
        }

        $latestPaid = $this->resolveLatestPaidPeriod($paidPeriods, $now);

        if ($latestPaid === null) {
            return $this->buildRestrictedSnapshot(
                account: $account,
                effectiveTier: $account->subscription_tier,
                restrictedSinceUtc: $trialEnds,
                duePeriod: $duePeriod,
                prepaidPeriod: $paidPeriods->first(),
            );
        }

        if ($latestPaid->confirmed_at !== null && $latestPaid->confirmed_at->utc()->gte($latestPaid->ends_at->utc())) {
            return $this->buildRestrictedSnapshot(
                account: $account,
                effectiveTier: $latestPaid->tier,
                restrictedSinceUtc: $latestPaid->ends_at->utc(),
                duePeriod: $duePeriod,
                latestPaidPeriod: $latestPaid,
            );
        }

        [$graceStartsAt, $graceEndsAt] = $this->resolveGraceWindow($latestPaid, $duePeriod);

        if ($now->lt($graceEndsAt)) {
            return $this->buildGraceSnapshot($account, $latestPaid, $duePeriod, $graceStartsAt, $graceEndsAt);
        }

        return $this->buildRestrictedSnapshot(
            account: $account,
            effectiveTier: $latestPaid->tier,
            restrictedSinceUtc: $graceEndsAt,
            duePeriod: $duePeriod,
            latestPaidPeriod: $latestPaid,
            currentPeriodStartsAtUtc: $latestPaid->starts_at->utc(),
            currentPeriodEndsAtUtc: $latestPaid->ends_at->utc(),
            graceStartsAtUtc: $graceStartsAt,
            graceEndsAtUtc: $graceEndsAt,
        );
    }

    /**
     * Filter and sort confirmed paid subscription periods chronologically.
     *
     * @param  Collection<int, SubscriptionPeriod>  $periods
     * @return Collection<int, SubscriptionPeriod>
     */
    protected function resolvePaidPeriods(Collection $periods): Collection
    {
        return $periods
            ->where('status', SubscriptionPeriodStatus::PAID)
            ->sortBy([
                ['starts_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    /**
     * Resolve the latest open due renewal period, if any.
     *
     * @param  Collection<int, SubscriptionPeriod>  $periods
     */
    protected function resolveDuePeriod(Collection $periods): ?SubscriptionPeriod
    {
        return $periods
            ->where('status', SubscriptionPeriodStatus::DUE)
            ->sortByDesc('id')
            ->first();
    }

    /**
     * Resolve the currently active paid period covering the given UTC instant.
     *
     * @param  Collection<int, SubscriptionPeriod>  $paidPeriods
     */
    protected function resolveActivePeriod(Collection $paidPeriods, CarbonImmutable $now): ?SubscriptionPeriod
    {
        return $paidPeriods->first(function (SubscriptionPeriod $period) use ($now): bool {
            return $period->starts_at->utc()->lte($now)
                && $now->lt($period->ends_at->utc())
                && $period->confirmed_at !== null
                && $period->confirmed_at->utc()->lt($period->ends_at->utc());
        });
    }

    /**
     * Resolve a confirmed future prepaid period scheduled after the active period.
     *
     * @param  Collection<int, SubscriptionPeriod>  $paidPeriods
     */
    protected function resolveNextPrepaidPeriod(
        Collection $paidPeriods,
        SubscriptionPeriod $activePeriod,
    ): ?SubscriptionPeriod {
        return $paidPeriods->first(
            fn (SubscriptionPeriod $period): bool => $period->id !== $activePeriod->id
                && $period->starts_at->utc()->gte($activePeriod->ends_at->utc())
        );
    }

    /**
     * Resolve the most recently ended paid period at or before the given UTC instant.
     *
     * @param  Collection<int, SubscriptionPeriod>  $paidPeriods
     */
    protected function resolveLatestPaidPeriod(Collection $paidPeriods, CarbonImmutable $now): ?SubscriptionPeriod
    {
        return $paidPeriods
            ->filter(fn (SubscriptionPeriod $period): bool => $period->ends_at->utc()->lte($now))
            ->last();
    }

    /**
     * Build a snapshot for an active 14-day trial (with or without a prepaid first paid term).
     */
    protected function buildTrialSnapshot(
        BillingAccount $account,
        ?SubscriptionPeriod $duePeriod,
        ?SubscriptionPeriod $prepaidPeriod = null,
    ): SubscriptionSnapshot {
        return $this->makeSnapshot(
            account: $account,
            status: SubscriptionStatus::TRIALING,
            effectiveTier: $account->subscription_tier,
            duePeriod: $duePeriod,
            prepaidPeriod: $prepaidPeriod,
            latestPaidPeriod: $prepaidPeriod,
            currentPeriodStartsAtUtc: $account->trial_starts_at->utc(),
            currentPeriodEndsAtUtc: $account->trial_ends_at->utc(),
        );
    }

    /**
     * Build a snapshot for an active paid subscription period.
     */
    protected function buildActiveSnapshot(
        BillingAccount $account,
        SubscriptionPeriod $activePeriod,
        ?SubscriptionPeriod $duePeriod,
        ?SubscriptionPeriod $nextPrepaid,
    ): SubscriptionSnapshot {
        return $this->makeSnapshot(
            account: $account,
            status: SubscriptionStatus::ACTIVE,
            effectiveTier: $activePeriod->tier,
            activePeriod: $activePeriod,
            duePeriod: $duePeriod,
            prepaidPeriod: $nextPrepaid,
            latestPaidPeriod: $activePeriod,
            currentPeriodStartsAtUtc: $activePeriod->starts_at->utc(),
            currentPeriodEndsAtUtc: $activePeriod->ends_at->utc(),
        );
    }

    /**
     * Build a snapshot for an overdue paid renewal currently within its grace window.
     */
    protected function buildGraceSnapshot(
        BillingAccount $account,
        SubscriptionPeriod $latestPaid,
        ?SubscriptionPeriod $duePeriod,
        CarbonImmutable $graceStartsAt,
        CarbonImmutable $graceEndsAt,
    ): SubscriptionSnapshot {
        return $this->makeSnapshot(
            account: $account,
            status: SubscriptionStatus::GRACE,
            effectiveTier: $latestPaid->tier,
            duePeriod: $duePeriod,
            latestPaidPeriod: $latestPaid,
            currentPeriodStartsAtUtc: $latestPaid->starts_at->utc(),
            currentPeriodEndsAtUtc: $latestPaid->ends_at->utc(),
            graceStartsAtUtc: $graceStartsAt,
            graceEndsAtUtc: $graceEndsAt,
        );
    }

    /**
     * Build a snapshot for a restricted subscription state.
     *
     * @param  list<string>  $blockingMessages
     */
    protected function buildRestrictedSnapshot(
        BillingAccount $account,
        SubscriptionTier $effectiveTier,
        CarbonImmutable $restrictedSinceUtc,
        ?SubscriptionPeriod $duePeriod,
        ?SubscriptionPeriod $prepaidPeriod = null,
        ?SubscriptionPeriod $latestPaidPeriod = null,
        ?CarbonImmutable $currentPeriodStartsAtUtc = null,
        ?CarbonImmutable $currentPeriodEndsAtUtc = null,
        ?CarbonImmutable $graceStartsAtUtc = null,
        ?CarbonImmutable $graceEndsAtUtc = null,
        bool $activationBlockedByQuota = false,
        array $blockingMessages = [],
    ): SubscriptionSnapshot {
        return $this->makeSnapshot(
            account: $account,
            status: SubscriptionStatus::RESTRICTED,
            effectiveTier: $effectiveTier,
            duePeriod: $duePeriod,
            prepaidPeriod: $prepaidPeriod,
            latestPaidPeriod: $latestPaidPeriod,
            currentPeriodStartsAtUtc: $currentPeriodStartsAtUtc,
            currentPeriodEndsAtUtc: $currentPeriodEndsAtUtc,
            graceStartsAtUtc: $graceStartsAtUtc,
            graceEndsAtUtc: $graceEndsAtUtc,
            restrictedSinceUtc: $restrictedSinceUtc,
            activationBlockedByQuota: $activationBlockedByQuota,
            blockingMessages: $blockingMessages,
        );
    }

    /**
     * Instantiate a SubscriptionSnapshot with shared account metadata and resolved entitlements.
     *
     * @param  list<string>  $blockingMessages
     */
    private function makeSnapshot(
        BillingAccount $account,
        SubscriptionStatus $status,
        SubscriptionTier $effectiveTier,
        ?SubscriptionPeriod $activePeriod = null,
        ?SubscriptionPeriod $duePeriod = null,
        ?SubscriptionPeriod $prepaidPeriod = null,
        ?SubscriptionPeriod $latestPaidPeriod = null,
        ?CarbonImmutable $currentPeriodStartsAtUtc = null,
        ?CarbonImmutable $currentPeriodEndsAtUtc = null,
        ?CarbonImmutable $graceStartsAtUtc = null,
        ?CarbonImmutable $graceEndsAtUtc = null,
        ?CarbonImmutable $restrictedSinceUtc = null,
        bool $activationBlockedByQuota = false,
        array $blockingMessages = [],
    ): SubscriptionSnapshot {
        return new SubscriptionSnapshot(
            status: $status,
            effectiveTier: $effectiveTier,
            entitlements: $this->businessSettings->entitlementsFor($effectiveTier),
            activePeriod: $activePeriod,
            duePeriod: $duePeriod,
            prepaidPeriod: $prepaidPeriod,
            latestPaidPeriod: $latestPaidPeriod,
            trialStartsAtUtc: $account->trial_starts_at->utc(),
            trialEndsAtUtc: $account->trial_ends_at->utc(),
            currentPeriodStartsAtUtc: $currentPeriodStartsAtUtc,
            currentPeriodEndsAtUtc: $currentPeriodEndsAtUtc,
            graceStartsAtUtc: $graceStartsAtUtc,
            graceEndsAtUtc: $graceEndsAtUtc,
            restrictedSinceUtc: $restrictedSinceUtc,
            scheduledTier: $account->scheduled_tier,
            activationBlockedByQuota: $activationBlockedByQuota,
            blockingMessages: $blockingMessages,
        );
    }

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
            $notices = $this->dispatchDueNotices($locked, $snapshot, $now);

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
        $snapshot = $this->snapshot($account, $now);
        $duePeriod = $this->ensureDueRenewalPeriodIfEligible($account, $snapshot, $now);

        if ($duePeriod === null) {
            return $snapshot;
        }

        $account->unsetRelation('subscriptionPeriods');

        return $this->snapshot($account, $now);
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
     * Dispatch eligible 3-day/1-day expiry reminders and lifecycle notices for the synchronized account.
     */
    protected function dispatchDueNotices(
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
     * Resolve the snapshotted grace window for an expired live paid period.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function resolveGraceWindow(SubscriptionPeriod $latestPaid, ?SubscriptionPeriod $duePeriod): array
    {
        if (
            $duePeriod !== null
            && $duePeriod->starts_at->utc()->equalTo($latestPaid->ends_at->utc())
            && $duePeriod->grace_ends_at !== null
        ) {
            return [
                ($duePeriod->grace_starts_at ?? $latestPaid->ends_at)->utc(),
                $duePeriod->grace_ends_at->utc(),
            ];
        }

        $graceStartsAt = $latestPaid->ends_at->utc();

        return [
            $graceStartsAt,
            $graceStartsAt->addHours($this->businessSettings->subscription_grace_duration_hours),
        ];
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
