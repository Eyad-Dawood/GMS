<?php

use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\User;
use App\Services\Billing\SubscriptionCalendarService;
use App\Services\Billing\SubscriptionLifecycleService;
use App\Services\Billing\SubscriptionSnapshotResolver;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

it('fixes BillingAccountFactory mutable timestamp bug and preserves exact 336-hour trial', function (): void {
    $frozen = CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC');
    travelTo($frozen);

    $account = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create();

    expect($account->trial_starts_at->utc()->toDateTimeString())->toBe('2027-01-01 10:00:00')
        ->and($account->trial_ends_at->utc()->toDateTimeString())->toBe('2027-01-15 10:00:00')
        ->and((int) $account->trial_starts_at->diffInHours($account->trial_ends_at))->toBe(336);
});

it('preserves full trial on early payment, restricts unpaid trial immediately, and starts late first payment at payment time', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $snapshots = app(SubscriptionSnapshotResolver::class);

    // Case 1: Early first payment during trial preserves entire 336-hour trial
    $start = CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC');
    travelTo($start);

    $earlyAccount = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create();
    $earlyGym = Gym::factory()->for($earlyAccount)->create(['timezone' => 'Africa/Cairo']);
    $earlyOwner = User::factory()->owner($earlyGym)->create();
    $earlyAccount->update(['billing_contact_user_id' => $earlyOwner->id]);

    travelTo($start->addDays(5)); // 2027-01-06 10:00:00 UTC

    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $earlyAccount), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'EARLY-001',
            'paid_at' => '2027-01-06 10:00:00',
        ])
        ->assertRedirect(route('platform.billing-accounts.show', $earlyAccount));

    $duringTrial = $snapshots->resolve($earlyAccount->fresh());
    expect($duringTrial->status)->toBe(SubscriptionStatus::TRIALING)
        ->and($duringTrial->prepaidPeriod)->not->toBeNull()
        ->and($duringTrial->prepaidPeriod->starts_at->utc()->toDateTimeString())->toBe('2027-01-15 10:00:00')
        ->and($duringTrial->prepaidPeriod->ends_at->utc()->toDateTimeString())->toBe('2027-02-15 10:00:00');

    // Still trialing right before trial expiry; active right at trial expiry
    travelTo(CarbonImmutable::parse('2027-01-15 09:59:59', 'UTC'));
    expect($snapshots->resolve($earlyAccount->fresh())->status)->toBe(SubscriptionStatus::TRIALING);

    travelTo(CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'));
    $afterTrial = $snapshots->resolve($earlyAccount->fresh());
    expect($afterTrial->status)->toBe(SubscriptionStatus::ACTIVE)
        ->and($afterTrial->currentPeriodEndsAtUtc?->toDateTimeString())->toBe('2027-02-15 10:00:00');

    // Case 2: Unpaid trial restricts immediately at expiry (no grace), and late payment starts at payment time
    travelTo($start);
    $lateAccount = BillingAccount::factory()->tier(SubscriptionTier::GROWTH)->create();
    $lateGym = Gym::factory()->for($lateAccount)->create(['timezone' => 'America/New_York']);
    $lateOwner = User::factory()->owner($lateGym)->create();
    $lateAccount->update(['billing_contact_user_id' => $lateOwner->id]);

    travelTo(CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'));
    $expiredTrialSnapshot = $snapshots->resolve($lateAccount->fresh());
    expect($expiredTrialSnapshot->status)->toBe(SubscriptionStatus::RESTRICTED)
        ->and($expiredTrialSnapshot->graceEndsAtUtc)->toBeNull()
        ->and($expiredTrialSnapshot->restrictedSinceUtc?->toDateTimeString())->toBe('2027-01-15 10:00:00');

    travelTo(CarbonImmutable::parse('2027-01-20 15:30:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $lateAccount), [
            'amount_egp' => '1000.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'LATE-001',
            'paid_at' => '2027-01-20 15:30:00',
        ])
        ->assertRedirect(route('platform.billing-accounts.show', $lateAccount));

    $restored = $snapshots->resolve($lateAccount->fresh());
    expect($restored->status)->toBe(SubscriptionStatus::ACTIVE)
        ->and($restored->currentPeriodStartsAtUtc?->toDateTimeString())->toBe('2027-01-20 15:30:00')
        ->and($restored->currentPeriodEndsAtUtc?->toDateTimeString())->toBe('2027-02-20 15:30:00');
});

it('exercises the Jan 31 2027 anchor fixture, grace snapshot immutability, delayed confirmation of elapsed purchase, and leap-year clamping', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $lifecycle = app(SubscriptionLifecycleService::class);
    $snapshots = app(SubscriptionSnapshotResolver::class);
    $calendar = app(SubscriptionCalendarService::class);

    // Leap-year clamping verification (2028-01-31 -> 2028-02-29 -> 2028-03-31 -> 2028-04-30 -> 2028-05-31)
    $leapJan31 = CarbonImmutable::parse('2028-01-31 10:00:00', 'UTC');
    $leapFeb = $calendar->nextMonthlyDeadline($leapJan31, 31, '10:00:00');
    $leapMar = $calendar->nextMonthlyDeadline($leapFeb, 31, '10:00:00');
    $leapApr = $calendar->nextMonthlyDeadline($leapMar, 31, '10:00:00');
    $leapMay = $calendar->nextMonthlyDeadline($leapApr, 31, '10:00:00');

    expect($leapFeb->toDateTimeString())->toBe('2028-02-29 10:00:00')
        ->and($leapMar->toDateTimeString())->toBe('2028-03-31 10:00:00')
        ->and($leapApr->toDateTimeString())->toBe('2028-04-30 10:00:00')
        ->and($leapMay->toDateTimeString())->toBe('2028-05-31 10:00:00');

    // Common handoff fixture: Jan 31, 2027 10:00 UTC anchor
    travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'UTC'));
    $account = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->expiredTrial(1)->create([
        'trial_starts_at' => CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'),
        'trial_ends_at' => CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'),
    ]);
    $gym = Gym::factory()->for($account)->create(['timezone' => 'Africa/Cairo']);
    $owner = User::factory()->owner($gym)->create();
    $account->update(['billing_contact_user_id' => $owner->id]);

    travelTo(CarbonImmutable::parse('2027-01-31 10:00:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $account), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'JAN31-FIRST',
            'paid_at' => '2027-01-31 10:00:00',
        ])
        ->assertRedirect();

    $activeJan31 = $snapshots->resolve($account->fresh());
    expect($activeJan31->status)->toBe(SubscriptionStatus::ACTIVE)
        ->and($activeJan31->currentPeriodEndsAtUtc?->toDateTimeString())->toBe('2027-02-28 10:00:00')
        ->and($gym->formatLocalDeadline($activeJan31->currentPeriodEndsAtUtc)?->format('Y-m-d H:i:s T'))
        ->toBe('2027-02-28 12:00:00 EET');

    // At Feb 28 10:00 UTC without a recorded decline -> enters GRACE automatically; scheduler snapshots 72h grace
    travelTo(CarbonImmutable::parse('2027-02-28 10:00:00', 'UTC'));
    $lifecycle->syncAccount($account->fresh());

    $inGrace = $snapshots->resolve($account->fresh());
    expect($inGrace->status)->toBe(SubscriptionStatus::GRACE)
        ->and($inGrace->graceEndsAtUtc?->toDateTimeString())->toBe('2027-03-03 10:00:00');

    // Changing grace duration setting + recording repeated failures cannot alter or extend the captured grace deadline
    $settings = app(BusinessSettings::class);
    $settings->subscription_grace_duration_hours = 240;
    $settings->save();

    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.failures.store', $account), [
            'failed_at' => '2027-03-01 12:00:00',
            'reason' => 'Bank transfer rejected',
            'currency' => BillingCurrency::EGP->value,
        ])
        ->assertRedirect();

    travelTo(CarbonImmutable::parse('2027-03-03 09:59:59', 'UTC'));
    expect($snapshots->resolve($account->fresh())->status)->toBe(SubscriptionStatus::GRACE)
        ->and($snapshots->resolve($account->fresh())->graceEndsAtUtc?->toDateTimeString())->toBe('2027-03-03 10:00:00');

    travelTo(CarbonImmutable::parse('2027-03-03 10:00:00', 'UTC'));
    expect($snapshots->resolve($account->fresh())->status)->toBe(SubscriptionStatus::RESTRICTED)
        ->and($snapshots->resolve($account->fresh())->restrictedSinceUtc?->toDateTimeString())->toBe('2027-03-03 10:00:00');

    // Restore default 72h setting
    $settings->subscription_grace_duration_hours = 72;
    $settings->save();

    // Subcase A: Payment made March 10 buys Feb 28 -> Mar 31 (preserving anchor day 31) and restores access when confirmed March 10
    $march10Account = $account->replicate();
    // Run directly on $account for March 10 renewal first, then test April 2 and delayed confirmation on cloned/fresh fixtures
    travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    post(route('platform.billing-accounts.payments.store', $account), [
        'amount_egp' => '500.00',
        'currency' => BillingCurrency::EGP->value,
        'external_reference' => 'MAR10-RENEWAL',
        'paid_at' => '2027-03-10 10:00:00',
    ])->assertRedirect();

    $mar10Snapshot = $snapshots->resolve($account->fresh());
    expect($mar10Snapshot->status)->toBe(SubscriptionStatus::ACTIVE)
        ->and($mar10Snapshot->currentPeriodStartsAtUtc?->toDateTimeString())->toBe('2027-02-28 10:00:00')
        ->and($mar10Snapshot->currentPeriodEndsAtUtc?->toDateTimeString())->toBe('2027-03-31 10:00:00')
        ->and($account->fresh()->billing_anchor_day)->toBe(31);

    // Subcase B: Payment made April 2 after continued suspension starts fresh April 2 -> May 2 term without March unpaid debt
    $apr2Account = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create([
        'trial_starts_at' => CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'),
        'trial_ends_at' => CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'),
    ]);
    $apr2Gym = Gym::factory()->for($apr2Account)->create(['timezone' => 'UTC']);
    $apr2Owner = User::factory()->owner($apr2Gym)->create();
    $apr2Account->update(['billing_contact_user_id' => $apr2Owner->id]);

    travelTo(CarbonImmutable::parse('2027-01-31 10:00:00', 'UTC'));
    post(route('platform.billing-accounts.payments.store', $apr2Account), [
        'amount_egp' => '500.00',
        'currency' => BillingCurrency::EGP->value,
        'external_reference' => 'APR2-BASE',
        'paid_at' => '2027-01-31 10:00:00',
    ])->assertRedirect();

    travelTo(CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC'));
    $lifecycle->syncAccount($apr2Account->fresh()); // materializes Feb 28 -> Mar 31 DUE

    travelTo(CarbonImmutable::parse('2027-04-02 10:00:00', 'UTC'));
    post(route('platform.billing-accounts.payments.store', $apr2Account), [
        'amount_egp' => '500.00',
        'currency' => BillingCurrency::EGP->value,
        'external_reference' => 'APR2-FRESH',
        'paid_at' => '2027-04-02 10:00:00',
    ])->assertRedirect();

    $apr2Snapshot = $snapshots->resolve($apr2Account->fresh());
    expect($apr2Snapshot->status)->toBe(SubscriptionStatus::ACTIVE)
        ->and($apr2Snapshot->currentPeriodStartsAtUtc?->toDateTimeString())->toBe('2027-04-02 10:00:00')
        ->and($apr2Snapshot->currentPeriodEndsAtUtc?->toDateTimeString())->toBe('2027-05-02 10:00:00')
        ->and($apr2Account->fresh()->billing_anchor_day)->toBe(2)
        ->and($apr2Account->subscriptionPeriods()->where('status', SubscriptionPeriodStatus::SUPERSEDED)->count())->toBe(1);

    // Subcase C: Delayed confirmation (April 5) of an already elapsed purchase (paid_at = March 10 for Feb 28 -> Mar 31) records history without reopening live access
    $elapsedAccount = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create([
        'trial_starts_at' => CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'),
        'trial_ends_at' => CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'),
    ]);
    $elapsedGym = Gym::factory()->for($elapsedAccount)->create(['timezone' => 'UTC']);
    $elapsedOwner = User::factory()->owner($elapsedGym)->create();
    $elapsedAccount->update(['billing_contact_user_id' => $elapsedOwner->id]);

    travelTo(CarbonImmutable::parse('2027-01-31 10:00:00', 'UTC'));
    post(route('platform.billing-accounts.payments.store', $elapsedAccount), [
        'amount_egp' => '500.00',
        'currency' => BillingCurrency::EGP->value,
        'external_reference' => 'ELAPSED-BASE',
        'paid_at' => '2027-01-31 10:00:00',
    ])->assertRedirect();

    travelTo(CarbonImmutable::parse('2027-04-05 10:00:00', 'UTC'));
    post(route('platform.billing-accounts.payments.store', $elapsedAccount), [
        'amount_egp' => '500.00',
        'currency' => BillingCurrency::EGP->value,
        'external_reference' => 'ELAPSED-LATE-CONFIRM',
        'paid_at' => '2027-03-10 10:00:00',
    ])->assertRedirect();

    $elapsedSnapshot = $snapshots->resolve($elapsedAccount->fresh());
    expect($elapsedSnapshot->status)->toBe(SubscriptionStatus::RESTRICTED)
        ->and($elapsedAccount->subscriptionPeriods()->where('status', SubscriptionPeriodStatus::PAID)->count())->toBe(2);
});
