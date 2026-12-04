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

        /** @var Collection<int, SubscriptionPeriod> $paidPeriods */
        $paidPeriods = $periods
            ->where('status', SubscriptionPeriodStatus::PAID)
            ->sortBy([
                ['starts_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        /** @var SubscriptionPeriod|null $duePeriod */
        $duePeriod = $periods
            ->where('status', SubscriptionPeriodStatus::DUE)
            ->sortByDesc('id')
            ->first();

        $trialStarts = $account->trial_starts_at->utc();
        $trialEnds = $account->trial_ends_at->utc();

        if ($paidPeriods->isEmpty()) {
            $status = $now->lt($trialEnds)
                ? SubscriptionStatus::TRIALING
                : SubscriptionStatus::RESTRICTED;

            return new SubscriptionSnapshot(
                status: $status,
                effectiveTier: $account->subscription_tier,
                entitlements: $this->businessSettings->entitlementsFor($account->subscription_tier),
                activePeriod: null,
                duePeriod: $duePeriod,
                prepaidPeriod: null,
                latestPaidPeriod: null,
                trialStartsAtUtc: $trialStarts,
                trialEndsAtUtc: $trialEnds,
                currentPeriodStartsAtUtc: $status === SubscriptionStatus::TRIALING ? $trialStarts : null,
                currentPeriodEndsAtUtc: $status === SubscriptionStatus::TRIALING ? $trialEnds : null,
                graceStartsAtUtc: null,
                graceEndsAtUtc: null,
                restrictedSinceUtc: $status === SubscriptionStatus::RESTRICTED ? $trialEnds : null,
                scheduledTier: $account->scheduled_tier,
            );
        }

        /** @var SubscriptionPeriod|null $activePeriod */
        $activePeriod = $paidPeriods->first(function (SubscriptionPeriod $period) use ($now): bool {
            return $period->starts_at->utc()->lte($now)
                && $now->lt($period->ends_at->utc())
                && $period->confirmed_at !== null
                && $period->confirmed_at->utc()->lt($period->ends_at->utc());
        });

        if ($activePeriod !== null) {
            $quotaEval = $this->quotaService->evaluate($account, $activePeriod->tier);

            if (! $quotaEval->eligible) {
                return new SubscriptionSnapshot(
                    status: SubscriptionStatus::RESTRICTED,
                    effectiveTier: $account->subscription_tier,
                    entitlements: $this->businessSettings->entitlementsFor($account->subscription_tier),
                    activePeriod: null,
                    duePeriod: $duePeriod,
                    prepaidPeriod: $activePeriod,
                    latestPaidPeriod: $activePeriod,
                    trialStartsAtUtc: $trialStarts,
                    trialEndsAtUtc: $trialEnds,
                    currentPeriodStartsAtUtc: null,
                    currentPeriodEndsAtUtc: null,
                    graceStartsAtUtc: null,
                    graceEndsAtUtc: null,
                    restrictedSinceUtc: $activePeriod->starts_at->utc(),
                    scheduledTier: $account->scheduled_tier,
                    activationBlockedByQuota: true,
                    blockingMessages: $quotaEval->blockingMessages,
                );
            }

            /** @var SubscriptionPeriod|null $nextPrepaid */
            $nextPrepaid = $paidPeriods->first(
                fn (SubscriptionPeriod $period): bool => $period->id !== $activePeriod->id
                    && $period->starts_at->utc()->gte($activePeriod->ends_at->utc())
            );

            return new SubscriptionSnapshot(
                status: SubscriptionStatus::ACTIVE,
                effectiveTier: $activePeriod->tier,
                entitlements: $this->businessSettings->entitlementsFor($activePeriod->tier),
                activePeriod: $activePeriod,
                duePeriod: $duePeriod,
                prepaidPeriod: $nextPrepaid,
                latestPaidPeriod: $activePeriod,
                trialStartsAtUtc: $trialStarts,
                trialEndsAtUtc: $trialEnds,
                currentPeriodStartsAtUtc: $activePeriod->starts_at->utc(),
                currentPeriodEndsAtUtc: $activePeriod->ends_at->utc(),
                graceStartsAtUtc: null,
                graceEndsAtUtc: null,
                restrictedSinceUtc: null,
                scheduledTier: $account->scheduled_tier,
            );
        }

        if ($now->lt($trialEnds)) {
            /** @var SubscriptionPeriod|null $prepaidTrialTerm */
            $prepaidTrialTerm = $paidPeriods->first(
                fn (SubscriptionPeriod $period): bool => $period->starts_at->utc()->gte($trialEnds)
            );

            return new SubscriptionSnapshot(
                status: SubscriptionStatus::TRIALING,
                effectiveTier: $account->subscription_tier,
                entitlements: $this->businessSettings->entitlementsFor($account->subscription_tier),
                activePeriod: null,
                duePeriod: $duePeriod,
                prepaidPeriod: $prepaidTrialTerm,
                latestPaidPeriod: $prepaidTrialTerm,
                trialStartsAtUtc: $trialStarts,
                trialEndsAtUtc: $trialEnds,
                currentPeriodStartsAtUtc: $trialStarts,
                currentPeriodEndsAtUtc: $trialEnds,
                graceStartsAtUtc: null,
                graceEndsAtUtc: null,
                restrictedSinceUtc: null,
                scheduledTier: $account->scheduled_tier,
            );
        }

        /** @var SubscriptionPeriod|null $latestPaid */
        $latestPaid = $paidPeriods
            ->filter(fn (SubscriptionPeriod $period): bool => $period->ends_at->utc()->lte($now))
            ->last();

        if ($latestPaid === null) {
            return new SubscriptionSnapshot(
                status: SubscriptionStatus::RESTRICTED,
                effectiveTier: $account->subscription_tier,
                entitlements: $this->businessSettings->entitlementsFor($account->subscription_tier),
                activePeriod: null,
                duePeriod: $duePeriod,
                prepaidPeriod: $paidPeriods->first(),
                latestPaidPeriod: null,
                trialStartsAtUtc: $trialStarts,
                trialEndsAtUtc: $trialEnds,
                currentPeriodStartsAtUtc: null,
                currentPeriodEndsAtUtc: null,
                graceStartsAtUtc: null,
                graceEndsAtUtc: null,
                restrictedSinceUtc: $trialEnds,
                scheduledTier: $account->scheduled_tier,
            );
        }

        if ($latestPaid->confirmed_at !== null && $latestPaid->confirmed_at->utc()->gte($latestPaid->ends_at->utc())) {
            return new SubscriptionSnapshot(
                status: SubscriptionStatus::RESTRICTED,
                effectiveTier: $latestPaid->tier,
                entitlements: $this->businessSettings->entitlementsFor($latestPaid->tier),
                activePeriod: null,
                duePeriod: $duePeriod,
                prepaidPeriod: null,
                latestPaidPeriod: $latestPaid,
                trialStartsAtUtc: $trialStarts,
                trialEndsAtUtc: $trialEnds,
                currentPeriodStartsAtUtc: null,
                currentPeriodEndsAtUtc: null,
                graceStartsAtUtc: null,
                graceEndsAtUtc: null,
                restrictedSinceUtc: $latestPaid->ends_at->utc(),
                scheduledTier: $account->scheduled_tier,
            );
        }

        [$graceStartsAt, $graceEndsAt] = $this->resolveGraceWindow($latestPaid, $duePeriod);

        if ($now->lt($graceEndsAt)) {
            return new SubscriptionSnapshot(
                status: SubscriptionStatus::GRACE,
                effectiveTier: $latestPaid->tier,
                entitlements: $this->businessSettings->entitlementsFor($latestPaid->tier),
                activePeriod: null,
                duePeriod: $duePeriod,
                prepaidPeriod: null,
                latestPaidPeriod: $latestPaid,
                trialStartsAtUtc: $trialStarts,
                trialEndsAtUtc: $trialEnds,
                currentPeriodStartsAtUtc: $latestPaid->starts_at->utc(),
                currentPeriodEndsAtUtc: $latestPaid->ends_at->utc(),
                graceStartsAtUtc: $graceStartsAt,
                graceEndsAtUtc: $graceEndsAt,
                restrictedSinceUtc: null,
                scheduledTier: $account->scheduled_tier,
            );
        }

        return new SubscriptionSnapshot(
            status: SubscriptionStatus::RESTRICTED,
            effectiveTier: $latestPaid->tier,
            entitlements: $this->businessSettings->entitlementsFor($latestPaid->tier),
            activePeriod: null,
            duePeriod: $duePeriod,
            prepaidPeriod: null,
            latestPaidPeriod: $latestPaid,
            trialStartsAtUtc: $trialStarts,
            trialEndsAtUtc: $trialEnds,
            currentPeriodStartsAtUtc: $latestPaid->starts_at->utc(),
            currentPeriodEndsAtUtc: $latestPaid->ends_at->utc(),
            graceStartsAtUtc: $graceStartsAt,
            graceEndsAtUtc: $graceEndsAt,
            restrictedSinceUtc: $graceEndsAt,
            scheduledTier: $account->scheduled_tier,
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
            /** @var BillingAccount $locked */
            $locked = BillingAccount::query()
                ->with(['billingContact', 'gyms', 'subscriptionPeriods'])
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $transitions = 0;
            $notices = 0;

            $previousStatus = $locked->subscription_status;
            $previousTier = $locked->subscription_tier;

            $snapshot = $this->snapshot($locked, $now);
            $duePeriod = $this->ensureDueRenewalPeriodIfEligible($locked, $snapshot, $now);

            if ($duePeriod !== null) {
                $locked->unsetRelation('subscriptionPeriods');
                $snapshot = $this->snapshot($locked, $now);
            }

            if ($snapshot->status === SubscriptionStatus::GRACE && $snapshot->graceStartsAtUtc !== null) {
                $transitions += $this->recordTransitionOnce(
                    account: $locked,
                    periodId: $snapshot->duePeriod?->id,
                    eventType: SubscriptionEventType::ENTERED_GRACE,
                    fromStatus: SubscriptionStatus::ACTIVE,
                    toStatus: SubscriptionStatus::GRACE,
                    fromTier: $previousTier,
                    toTier: $snapshot->effectiveTier,
                    effectiveAt: $snapshot->graceStartsAtUtc,
                    recordedAt: $now,
                    dedupPeriodId: $snapshot->duePeriod?->id,
                );
            }

            if ($snapshot->status === SubscriptionStatus::RESTRICTED && $snapshot->restrictedSinceUtc !== null) {
                if ($snapshot->graceStartsAtUtc !== null && $snapshot->duePeriod !== null) {
                    $transitions += $this->recordTransitionOnce(
                        account: $locked,
                        periodId: $snapshot->duePeriod->id,
                        eventType: SubscriptionEventType::ENTERED_GRACE,
                        fromStatus: SubscriptionStatus::ACTIVE,
                        toStatus: SubscriptionStatus::GRACE,
                        fromTier: $previousTier,
                        toTier: $snapshot->effectiveTier,
                        effectiveAt: $snapshot->graceStartsAtUtc,
                        recordedAt: $now,
                        dedupPeriodId: $snapshot->duePeriod->id,
                    );
                }

                $fromStatus = $snapshot->graceStartsAtUtc !== null
                    ? SubscriptionStatus::GRACE
                    : SubscriptionStatus::TRIALING;

                $transitions += $this->recordTransitionOnce(
                    account: $locked,
                    periodId: $snapshot->duePeriod?->id,
                    eventType: SubscriptionEventType::RESTRICTED,
                    fromStatus: $fromStatus,
                    toStatus: SubscriptionStatus::RESTRICTED,
                    fromTier: $previousTier,
                    toTier: $snapshot->effectiveTier,
                    effectiveAt: $snapshot->restrictedSinceUtc,
                    recordedAt: $now,
                    dedupPeriodId: $snapshot->duePeriod?->id,
                );
            }

            if (
                $snapshot->status === SubscriptionStatus::ACTIVE
                && $snapshot->activePeriod !== null
                && $previousStatus !== SubscriptionStatus::ACTIVE
            ) {
                $transitions += $this->recordTransitionOnce(
                    account: $locked,
                    periodId: $snapshot->activePeriod->id,
                    eventType: SubscriptionEventType::ACTIVATED,
                    fromStatus: $previousStatus,
                    toStatus: SubscriptionStatus::ACTIVE,
                    fromTier: $previousTier,
                    toTier: $snapshot->effectiveTier,
                    effectiveAt: $snapshot->activePeriod->starts_at->utc(),
                    recordedAt: $now,
                    dedupPeriodId: $snapshot->activePeriod->id,
                );
            }

            if (
                $locked->subscription_status !== $snapshot->status
                || $locked->subscription_tier !== $snapshot->effectiveTier
            ) {
                $locked->update([
                    'subscription_status' => $snapshot->status,
                    'subscription_tier' => $snapshot->effectiveTier,
                    'updated_at' => $now,
                ]);
            }

            $notices += $this->dispatchDueNotices($locked, $snapshot, $now);

            return new LifecycleSyncResult(
                accountsProcessed: 1,
                transitionsRecorded: $transitions,
                noticesQueued: $notices,
            );
        });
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
        $queued = 0;

        if ($snapshot->status === SubscriptionStatus::TRIALING && $snapshot->prepaidPeriod === null) {
            $trialEnds = $snapshot->trialEndsAtUtc;
            $threeDaysBefore = $trialEnds->subHours(SubscriptionNoticeType::TRIAL_EXPIRING_3D->offsetHours());
            $oneDayBefore = $trialEnds->subHours(SubscriptionNoticeType::TRIAL_EXPIRING_1D->offsetHours());

            if ($now->gte($threeDaysBefore) && $now->lt($oneDayBefore)) {
                $queued += (int) $this->queueNoticeIfNotSent(
                    account: $account,
                    noticeType: SubscriptionNoticeType::TRIAL_EXPIRING_3D,
                    deduplicationKey: "trial_expiring_3d:account:{$account->id}:trial:{$trialEnds->timestamp}",
                    effectiveAtUtc: $threeDaysBefore,
                    tier: $snapshot->effectiveTier,
                    deadlineUtc: $trialEnds,
                    queuedAtUtc: $now,
                );
            } elseif ($now->gte($oneDayBefore) && $now->lt($trialEnds)) {
                $queued += (int) $this->queueNoticeIfNotSent(
                    account: $account,
                    noticeType: SubscriptionNoticeType::TRIAL_EXPIRING_1D,
                    deduplicationKey: "trial_expiring_1d:account:{$account->id}:trial:{$trialEnds->timestamp}",
                    effectiveAtUtc: $oneDayBefore,
                    tier: $snapshot->effectiveTier,
                    deadlineUtc: $trialEnds,
                    queuedAtUtc: $now,
                );
            }
        }

        if (
            $snapshot->status === SubscriptionStatus::ACTIVE
            && $snapshot->activePeriod !== null
            && $snapshot->prepaidPeriod === null
        ) {
            $period = $snapshot->activePeriod;
            $periodEnds = $period->ends_at->utc();
            $threeDaysBefore = $periodEnds->subHours(SubscriptionNoticeType::PAID_EXPIRING_3D->offsetHours());
            $oneDayBefore = $periodEnds->subHours(SubscriptionNoticeType::PAID_EXPIRING_1D->offsetHours());

            if ($now->gte($threeDaysBefore) && $now->lt($oneDayBefore)) {
                $queued += (int) $this->queueNoticeIfNotSent(
                    account: $account,
                    noticeType: SubscriptionNoticeType::PAID_EXPIRING_3D,
                    deduplicationKey: "paid_expiring_3d:account:{$account->id}:period:{$period->id}",
                    effectiveAtUtc: $threeDaysBefore,
                    tier: $snapshot->effectiveTier,
                    deadlineUtc: $periodEnds,
                    subscriptionPeriodId: $period->id,
                    queuedAtUtc: $now,
                );
            } elseif ($now->gte($oneDayBefore) && $now->lt($periodEnds)) {
                $queued += (int) $this->queueNoticeIfNotSent(
                    account: $account,
                    noticeType: SubscriptionNoticeType::PAID_EXPIRING_1D,
                    deduplicationKey: "paid_expiring_1d:account:{$account->id}:period:{$period->id}",
                    effectiveAtUtc: $oneDayBefore,
                    tier: $snapshot->effectiveTier,
                    deadlineUtc: $periodEnds,
                    subscriptionPeriodId: $period->id,
                    queuedAtUtc: $now,
                );
            }
        }

        if ($snapshot->status === SubscriptionStatus::GRACE && $snapshot->duePeriod !== null && $snapshot->graceEndsAtUtc !== null) {
            $queued += (int) $this->queueNoticeIfNotSent(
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

        if ($snapshot->status === SubscriptionStatus::RESTRICTED) {
            if ($snapshot->latestPaidPeriod === null && $snapshot->duePeriod === null) {
                $queued += (int) $this->queueNoticeIfNotSent(
                    account: $account,
                    noticeType: SubscriptionNoticeType::TRIAL_EXPIRED_RESTRICTED,
                    deduplicationKey: "trial_expired_restricted:account:{$account->id}:trial:{$snapshot->trialEndsAtUtc->timestamp}",
                    effectiveAtUtc: $snapshot->trialEndsAtUtc,
                    tier: $snapshot->effectiveTier,
                    deadlineUtc: $snapshot->trialEndsAtUtc,
                    queuedAtUtc: $now,
                );
            } elseif ($snapshot->duePeriod !== null && $snapshot->restrictedSinceUtc !== null) {
                $queued += (int) $this->queueNoticeIfNotSent(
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
        }

        return $queued;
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
        ?int $dedupPeriodId,
    ): int {
        $exists = SubscriptionEvent::query()
            ->where('billing_account_id', $account->id)
            ->where('event_type', $eventType->value)
            ->where('effective_at', $effectiveAt)
            ->when(
                $dedupPeriodId !== null,
                fn ($query) => $query->where('subscription_period_id', $dedupPeriodId)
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
