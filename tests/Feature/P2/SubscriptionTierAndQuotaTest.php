<?php

use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Services\Billing\SubscriptionLifecycleService;
use App\Services\Billing\SubscriptionSnapshotResolver;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

it('handles unpaid trial tier changes, prepaid trial change refusal, audited revision, and committed price history', function (): void {
    travelTo(CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'));

    $superAdmin = User::factory()->superAdmin()->create();
    $account = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create();
    $gym = Gym::factory()->for($account)->create(['timezone' => 'UTC']);
    $owner = User::factory()->owner($gym)->create();
    $account->update(['billing_contact_user_id' => $owner->id]);

    // Unpaid trial changes across all 3 tiers keep exact trial_starts_at & trial_ends_at
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.trial-tier', $account), ['tier' => SubscriptionTier::GROWTH->value])
        ->assertRedirect();
    expect($account->fresh()->subscription_tier)->toBe(SubscriptionTier::GROWTH)
        ->and($account->fresh()->trial_ends_at->utc()->toDateTimeString())->toBe('2027-01-15 10:00:00');

    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.trial-tier', $account), ['tier' => SubscriptionTier::ENTERPRISE->value])
        ->assertRedirect();
    expect($account->fresh()->subscription_tier)->toBe(SubscriptionTier::ENTERPRISE);

    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.trial-tier', $account), ['tier' => SubscriptionTier::STARTER->value])
        ->assertRedirect();
    expect($account->fresh()->subscription_tier)->toBe(SubscriptionTier::STARTER);

    // Prepay first Starter term during trial
    travelTo(CarbonImmutable::parse('2027-01-05 10:00:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $account), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'PREPAID-STARTER-01',
            'paid_at' => '2027-01-05 10:00:00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $prepaidPeriod = $account->subscriptionPeriods()->firstOrFail();
    expect($prepaidPeriod->agreed_amount_piasters)->toBe(50000);

    // Ordinary trial change is denied once prepaid term is confirmed
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.trial-tier', $account), ['tier' => SubscriptionTier::GROWTH->value])
        ->assertStatus(409);

    // Updating global Starter price in settings leaves already-committed period price intact
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-settings.update'), [
            'starter_monthly_price_egp' => '750.00',
            'growth_monthly_price_egp' => '1200.00',
            'subscription_grace_duration_hours' => 72,
        ])
        ->assertRedirect();

    expect($prepaidPeriod->fresh()->agreed_amount_piasters)->toBe(50000)
        ->and(app(BusinessSettings::class)->starter_monthly_price_piasters)->toBe(75000);

    // Audited prepaid trial revision to Growth uses new Growth EGP 1200.00 price + preserves old period & payment
    travelTo(CarbonImmutable::parse('2027-01-06 10:00:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.periods.revise', [$account, $prepaidPeriod]), [
            'tier' => SubscriptionTier::GROWTH->value,
            'reason' => 'Owner upgraded during trial with supplemental transfer',
            'amount_egp' => '1200.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'PREPAID-GROWTH-REV-02',
            'paid_at' => '2027-01-06 10:00:00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($prepaidPeriod->fresh()->status)->toBe(SubscriptionPeriodStatus::SUPERSEDED)
        ->and($account->fresh()->subscription_tier)->toBe(SubscriptionTier::GROWTH)
        ->and($account->subscriptionPeriods()->where('status', SubscriptionPeriodStatus::PAID)->firstOrFail()->agreed_amount_piasters)->toBe(120000)
        ->and($account->subscriptionPayments()->count())->toBe(2);
});

it('schedules paid tier changes for renewal, keeps previous tier during grace, and blocks over-cap downgrades until explicitly resolved', function (): void {
    config(['rate_limiting.enabled' => false]);
    travelTo(CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'));

    $superAdmin = User::factory()->superAdmin()->create();
    $lifecycle = app(SubscriptionLifecycleService::class);
    $snapshots = app(SubscriptionSnapshotResolver::class);

    $account = BillingAccount::factory()->tier(SubscriptionTier::ENTERPRISE)->create();
    $gymA = Gym::factory()->for($account)->create(['timezone' => 'UTC']);
    $owner = User::factory()->owner($gymA)->create();
    $account->update(['billing_contact_user_id' => $owner->id]);

    // Negotiated Enterprise price is required before settling Enterprise
    travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $account), [
            'amount_egp' => '2500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'ENT-NO-PRICE',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertSessionHasErrors('tier');

    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.enterprise-price', $account), [
            'negotiated_enterprise_price_egp' => '2500.00',
        ])
        ->assertRedirect();

    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $account), [
            'amount_egp' => '2500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'ENT-FIRST-01',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertRedirect();

    // Move into active Enterprise period (Jan 15 -> Feb 15) and schedule valid 1-location downgrade to Starter
    travelTo(CarbonImmutable::parse('2027-01-20 10:00:00', 'UTC'));

    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.schedule-tier', $account), [
            'tier' => SubscriptionTier::STARTER->value,
        ])
        ->assertRedirect();

    expect($snapshots->resolve($account->fresh())->effectiveTier)->toBe(SubscriptionTier::ENTERPRISE)
        ->and($account->fresh()->scheduled_tier)->toBe(SubscriptionTier::STARTER);

    // Add a 2nd Enterprise sibling gym before renewal -> scheduled Starter downgrade is now over location cap (2 > 1)
    $gymB = Gym::factory()->for($account)->create(['timezone' => 'UTC']);

    // At Feb 16 (unpaid grace): previous tier Enterprise remains active and operations stay open
    travelTo(CarbonImmutable::parse('2027-02-16 10:00:00', 'UTC'));
    $lifecycle->syncAccount($account->fresh());
    $graceSnapshot = $snapshots->resolve($account->fresh());

    expect($graceSnapshot->status)->toBe(SubscriptionStatus::GRACE)
        ->and($graceSnapshot->effectiveTier)->toBe(SubscriptionTier::ENTERPRISE);

    /** @var SubscriptionPeriod $duePeriod */
    $duePeriod = $graceSnapshot->duePeriod;
    expect($duePeriod->tier)->toBe(SubscriptionTier::STARTER)
        ->and($duePeriod->agreed_amount_piasters)->toBe(50000);

    // Attempt to confirm externally collected Starter money -> refused with clear location cap explanation; both gyms survive!
    travelTo(CarbonImmutable::parse('2027-02-16 14:00:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $account), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'STARTER-INVALID-02',
            'paid_at' => '2027-02-16 12:00:00',
            'subscription_period_id' => $duePeriod->id,
        ])
        ->assertSessionHasErrors('subscription_period_id');

    expect($account->gyms()->count())->toBe(2)
        ->and($duePeriod->fresh()->status)->toBe(SubscriptionPeriodStatus::DUE);

    // Cancel check works too, or explicit SuperAdmin resolution on the DUE period resolves to Enterprise at agreed terms
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.periods.revise', [$account, $duePeriod]), [
            'tier' => SubscriptionTier::ENTERPRISE->value,
            'reason' => 'Account holds 2 locations; resolved to Enterprise terms',
        ])
        ->assertRedirect();

    $resolvedDue = $account->subscriptionPeriods()->where('status', SubscriptionPeriodStatus::DUE)->firstOrFail();
    expect($resolvedDue->tier)->toBe(SubscriptionTier::ENTERPRISE)
        ->and($resolvedDue->agreed_amount_piasters)->toBe(250000)
        ->and($resolvedDue->grace_ends_at?->utc()->toDateTimeString())->toBe('2027-02-18 10:00:00')
        ->and($account->fresh()->scheduled_tier)->toBeNull();

    // Confirm resolved Enterprise payment -> succeeds!
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $account), [
            'amount_egp' => '2500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'ENT-RESOLVED-02',
            'paid_at' => '2027-02-16 14:00:00',
            'subscription_period_id' => $resolvedDue->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settled = $snapshots->resolve($account->fresh());
    expect($settled->status)->toBe(SubscriptionStatus::ACTIVE)
        ->and($settled->effectiveTier)->toBe(SubscriptionTier::ENTERPRISE);

    // Also test cancelScheduledTierChange cleanly
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.schedule-tier', $account), ['tier' => SubscriptionTier::GROWTH->value])
        ->assertSessionHasErrors('tier'); // over 2-location cap even for Growth!

    // Remove 2nd gym fixture to verify Growth scheduling & cancellation
    $gymB->delete();
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.schedule-tier', $account), ['tier' => SubscriptionTier::GROWTH->value])
        ->assertRedirect();
    expect($account->fresh()->scheduled_tier)->toBe(SubscriptionTier::GROWTH);

    delete(route('platform.billing-accounts.cancel-schedule-tier', $account))->assertRedirect();
    expect($account->fresh()->scheduled_tier)->toBeNull();
});
