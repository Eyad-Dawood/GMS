<?php

use App\DTOs\Billing\ConfirmManualPaymentData;
use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionPaymentStatus;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\Billing\SubscriptionBillingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

it('rejects short, excess, non-EGP, future-dated, and cross-account/period payments and handles idempotent replay vs reference conflicts', function (): void {
    config(['rate_limiting.enabled' => false]);
    travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'UTC'));

    $superAdmin = User::factory()->superAdmin()->create();
    $accountA = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create([
        'trial_starts_at' => CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'),
        'trial_ends_at' => CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'),
    ]);
    $gymA = Gym::factory()->for($accountA)->create();
    $ownerA = User::factory()->owner($gymA)->create();
    $accountA->update(['billing_contact_user_id' => $ownerA->id]);

    $accountB = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create();
    $gymB = Gym::factory()->for($accountB)->create();
    $ownerB = User::factory()->owner($gymB)->create();
    $accountB->update(['billing_contact_user_id' => $ownerB->id]);

    // Short amount
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountA), [
            'amount_egp' => '499.99',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'SHORT-01',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertSessionHasErrors('amount_egp');

    // Excess amount
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountA), [
            'amount_egp' => '500.01',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'EXCESS-01',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertSessionHasErrors('amount_egp');

    // Invalid currency
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountA), [
            'amount_egp' => '500.00',
            'currency' => 'USD',
            'external_reference' => 'USD-01',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertSessionHasErrors('currency');

    // Future paid_at
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountA), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'FUTURE-01',
            'paid_at' => '2027-01-10 11:00:00',
        ])
        ->assertSessionHasErrors('paid_at');

    expect($accountA->subscriptionPayments()->count())->toBe(0);

    // Valid payment confirmation (lowercase ref normalized to uppercase)
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountA), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => '  bank-ref-100 ',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertRedirect();

    expect($accountA->subscriptionPayments()->count())->toBe(1)
        ->and($accountA->subscriptionPayments()->firstOrFail()->external_reference)->toBe('BANK-REF-100');

    // Idempotent replay with identical reference & payload produces zero duplicate effects
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountA), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'BANK-REF-100',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', __('billing.payment_replayed'));

    expect($accountA->subscriptionPayments()->count())->toBe(1);

    // Reusing reference on another account or with mismatched details returns 409 Conflict
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountB), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'BANK-REF-100',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertStatus(409);

    expect($accountB->subscriptionPayments()->count())->toBe(0);

    // Localized Arabic error verification
    app()->setLocale('ar');
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $accountB), [
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'BANK-REF-100',
            'paid_at' => '2027-01-10 10:00:00',
        ])
        ->assertStatus(409);
    expect(__('billing.external_reference_conflict'))->not->toBe('billing.external_reference_conflict');
    app()->setLocale('en');
});

it('ignores stale declines after settlement and supports audited, idempotent payment corrections against original deadlines', function (): void {
    travelTo(CarbonImmutable::parse('2027-01-16 10:00:00', 'UTC'));

    $superAdmin = User::factory()->superAdmin()->create();
    $billingService = app(SubscriptionBillingService::class);

    $account = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create([
        'trial_starts_at' => CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'),
        'trial_ends_at' => CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'),
    ]);
    $gym = Gym::factory()->for($account)->create();
    $owner = User::factory()->owner($gym)->create();
    $account->update(['billing_contact_user_id' => $owner->id]);

    // Confirm payment #1 (2027-01-16 -> 2027-02-16)
    $firstResult = $billingService->confirmManualPayment(
        $superAdmin,
        $account,
        ConfirmManualPaymentData::fromArray([
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'PAY-M1',
            'paid_at' => '2027-01-16 10:00:00',
        ]),
    );

    // Stale failure dated before confirmation is logged as ignored_as_stale without altering ACTIVE status
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.failures.store', $account), [
            'failed_at' => '2027-01-16 09:00:00',
            'reason' => 'Delayed bank webhook decline from earlier attempt',
            'currency' => BillingCurrency::EGP->value,
            'subscription_period_id' => $firstResult->period->id,
        ])
        ->assertRedirect();

    $failure = $account->subscriptionPaymentFailures()->firstOrFail();
    expect($failure->ignored_as_stale)->toBeTrue()
        ->and($account->fresh()->subscription_status)->toBe(SubscriptionStatus::ACTIVE);

    // Move to Feb 17 (grace), settle renewal (2027-02-16 -> 2027-03-16), then move to Feb 25 (past original Feb 19 grace!)
    travelTo(CarbonImmutable::parse('2027-02-17 10:00:00', 'UTC'));
    $renewalResult = $billingService->confirmManualPayment(
        $superAdmin,
        $account->fresh(),
        ConfirmManualPaymentData::fromArray([
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'PAY-M2-MISTAKE',
            'paid_at' => '2027-02-17 10:00:00',
        ]),
    );

    travelTo(CarbonImmutable::parse('2027-02-25 10:00:00', 'UTC'));

    // Correct mistaken payment #2 -> preserves original payment, reverts period #2 to DUE, recalculates status to RESTRICTED (original Feb 19 grace already passed!)
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.correct', [$account, $renewalResult->payment]), [
            'correction_reference' => 'corr-m2-01',
            'reason' => 'Confirmed against wrong bank statement line',
        ])
        ->assertRedirect();

    /** @var SubscriptionPayment $reversedPayment */
    $reversedPayment = $renewalResult->payment->fresh();
    expect($reversedPayment->status)->toBe(SubscriptionPaymentStatus::REVERSED)
        ->and($reversedPayment->amount_piasters)->toBe(50000)
        ->and($reversedPayment->correction)->not->toBeNull()
        ->and($reversedPayment->correction->correction_reference)->toBe('CORR-M2-01')
        ->and((int) $reversedPayment->correction->corrected_by_user_id)->toBe($superAdmin->id)
        ->and($renewalResult->period->fresh()->status)->toBe(SubscriptionPeriodStatus::DUE)
        ->and($renewalResult->period->fresh()->grace_ends_at?->utc()->toDateTimeString())->toBe('2027-02-19 10:00:00')
        ->and($account->fresh()->subscription_status)->toBe(SubscriptionStatus::RESTRICTED);

    // Replaying the exact same correction has one effect
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.correct', [$account, $renewalResult->payment]), [
            'correction_reference' => 'CORR-M2-01',
            'reason' => 'Confirmed against wrong bank statement line',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', __('billing.correction_replayed'));

    expect($account->subscriptionPaymentCorrections()->count())->toBe(1);

    // Trying to correct with a different correction reference once already reversed returns 409
    post(route('platform.billing-accounts.payments.correct', [$account, $renewalResult->payment]), [
        'correction_reference' => 'CORR-M2-SECOND',
        'reason' => 'Duplicate attempt',
    ])->assertStatus(409);
});
