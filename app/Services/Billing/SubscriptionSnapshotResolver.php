<?php

namespace App\Services\Billing;

use App\DTOs\Billing\SubscriptionSnapshot;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\SubscriptionPeriod;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class SubscriptionSnapshotResolver
{
    public function __construct(
        protected BusinessSettings $businessSettings,
        protected SubscriptionQuotaService $quotaService,
    ) {}

    /**
     * Evaluate the live subscription state and effective tier at the given UTC instant without requiring scheduler catch-up.
     */
    public function resolve(BillingAccount $account, ?CarbonImmutable $at = null): SubscriptionSnapshot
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
}
