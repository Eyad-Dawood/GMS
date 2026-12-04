<?php

use App\DTOs\Billing\ConfirmManualPaymentData;
use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionEventType;
use App\Enums\Billing\SubscriptionNoticeType;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\User;
use App\Notifications\Billing\SubscriptionLifecycleNotification;
use App\Services\Billing\SubscriptionAccessPolicy;
use App\Services\Billing\SubscriptionBillingService;
use App\Services\Billing\SubscriptionLifecycleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

it('sends deduplicated 3d/1d reminders and lifecycle notices strictly to the billing contact and catches up missed transitions on delayed runs', function (): void {
    Notification::fake();

    $start = CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC');
    travelTo($start);

    $superAdmin = User::factory()->superAdmin()->create();
    $account = BillingAccount::factory()->enterprisePrice(250000)->create();
    $gymA = Gym::factory()->for($account)->create(['timezone' => 'Africa/Cairo']);
    $gymB = Gym::factory()->for($account)->create(['timezone' => 'America/New_York']);
    $contactOwner = User::factory()->owner($gymA)->create(['email' => 'contact-owner@gms.local']);
    $secondOwner = User::factory()->owner($gymB)->create(['email' => 'sibling-owner@gms.local']);
    $account->update(['billing_contact_user_id' => $contactOwner->id]);

    // 3 days before trial end (Jan 12 10:00 UTC)
    travelTo(CarbonImmutable::parse('2027-01-12 10:00:00', 'UTC'));
    Artisan::call('gms:process-subscriptions');
    Artisan::call('gms:process-subscriptions'); // rerun deduplicates

    Notification::assertSentToTimes($contactOwner, SubscriptionLifecycleNotification::class, 1);
    Notification::assertNothingSentTo($secondOwner);
    Notification::assertSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::TRIAL_EXPIRING_3D);

    // 1 day before trial end (Jan 14 10:00 UTC)
    travelTo(CarbonImmutable::parse('2027-01-14 10:00:00', 'UTC'));
    Artisan::call('gms:process-subscriptions');
    Notification::assertSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::TRIAL_EXPIRING_1D);
    Notification::assertNothingSentTo($secondOwner);

    // Unpaid trial expires -> sends ONE TRIAL_EXPIRED_RESTRICTED notice
    travelTo(CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'));
    Artisan::call('gms:process-subscriptions');
    Artisan::call('gms:process-subscriptions');
    Notification::assertSentToTimes($contactOwner, SubscriptionLifecycleNotification::class, 3);
    Notification::assertSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::TRIAL_EXPIRED_RESTRICTED);

    // Confirm payment on Jan 15 12:00 UTC -> restores access & sends SUBSCRIPTION_RESTORED to contact only
    travelTo(CarbonImmutable::parse('2027-01-15 12:00:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $account), [
            'amount_egp' => '2500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'NOTIF-PAY-01',
            'paid_at' => '2027-01-15 12:00:00',
        ])
        ->assertRedirect();

    Notification::assertSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::SUBSCRIPTION_RESTORED);
    Notification::assertNothingSentTo($secondOwner);

    // Paid 3-day and 1-day reminders before Feb 15 12:00 UTC expiry
    travelTo(CarbonImmutable::parse('2027-02-12 12:00:00', 'UTC'));
    Artisan::call('gms:process-subscriptions');
    Notification::assertSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::PAID_EXPIRING_3D);

    travelTo(CarbonImmutable::parse('2027-02-14 12:00:00', 'UTC'));
    Artisan::call('gms:process-subscriptions');
    Notification::assertSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::PAID_EXPIRING_1D);

    // Delayed scheduler scenario: do NOT run at Feb 15 12:00 (grace) or Feb 18 12:00 (restriction).
    // Verify live policy already enforces RESTRICTED on Feb 19 BEFORE scheduler catches up,
    // then run scheduler and check catch-up transition history records both ENTERED_GRACE and RESTRICTED with original effective_at timestamps!
    travelTo(CarbonImmutable::parse('2027-02-19 12:00:00', 'UTC'));
    expect(app(SubscriptionAccessPolicy::class)->evaluate($gymA)->status)->toBe(SubscriptionStatus::RESTRICTED)
        ->and($account->fresh()->subscription_status)->toBe(SubscriptionStatus::ACTIVE); // DB column still stale before scheduler catch-up

    Artisan::call('gms:process-subscriptions');

    expect($account->fresh()->subscription_status)->toBe(SubscriptionStatus::RESTRICTED);

    $graceEvent = $account->subscriptionEvents()->where('event_type', SubscriptionEventType::ENTERED_GRACE)->latest('id')->first();
    $restrictedEvent = $account->subscriptionEvents()->where('event_type', SubscriptionEventType::RESTRICTED)->latest('id')->first();

    expect($graceEvent)->not->toBeNull()
        ->and($graceEvent->effective_at->utc()->toDateTimeString())->toBe('2027-02-15 12:00:00')
        ->and($restrictedEvent)->not->toBeNull()
        ->and($restrictedEvent->effective_at->utc()->toDateTimeString())->toBe('2027-02-18 12:00:00');

    Notification::assertSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::SUBSCRIPTION_RESTRICTED);
    Notification::assertNotSentTo($contactOwner, fn (SubscriptionLifecycleNotification $n) => $n->noticeType === SubscriptionNoticeType::GRACE_ENTERED);
    Notification::assertNothingSentTo($secondOwner);
});

it('dispatches zero notifications when a billing sync or payment transaction rolls back', function (): void {
    travelTo(CarbonImmutable::parse('2027-01-12 10:00:00', 'UTC'));
    $account = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create([
        'trial_starts_at' => CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'),
        'trial_ends_at' => CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'),
    ]);
    $gym = Gym::factory()->for($account)->create();
    $owner = User::factory()->owner($gym)->create();
    $account->update(['billing_contact_user_id' => $owner->id]);

    $lifecycle = app(SubscriptionLifecycleService::class);
    $billingService = app(SubscriptionBillingService::class);
    $superAdmin = User::factory()->superAdmin()->create();

    // Real database queue respects DB::afterCommit() savepoint rollback inside transactions
    config(['queue.default' => 'database']);

    expect(function () use ($lifecycle, $account): void {
        DB::transaction(function () use ($lifecycle, $account): void {
            $lifecycle->syncAccount($account);
            throw new RuntimeException('Simulated post-sync failure');
        });
    })->toThrow(RuntimeException::class);

    expect($account->subscriptionNoticeDeliveries()->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);

    // Verify committed sync queues SendQueuedNotifications with afterCommit = true and configured retry settings
    Queue::fake();
    $lifecycle->syncAccount($account->fresh());
    Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job): bool {
        return $job->afterCommit === true
            && $job->notification instanceof SubscriptionLifecycleNotification
            && $job->notification->tries === (int) config('notifications.tries');
    });

    // Paid-ahead suppression check: confirm payment early, then ensure 3d/1d trial reminders do NOT fire
    Notification::fake();
    $accountTwo = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create([
        'trial_starts_at' => CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'),
        'trial_ends_at' => CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'),
    ]);
    $gymTwo = Gym::factory()->for($accountTwo)->create();
    $ownerTwo = User::factory()->owner($gymTwo)->create();
    $accountTwo->update(['billing_contact_user_id' => $ownerTwo->id]);

    travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'UTC'));
    $billingService->confirmManualPayment(
        $superAdmin,
        $accountTwo,
        ConfirmManualPaymentData::fromArray([
            'amount_egp' => '500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'PREPAID-SUPPRESS-01',
            'paid_at' => '2027-01-10 10:00:00',
        ]),
    );

    travelTo(CarbonImmutable::parse('2027-01-12 10:00:00', 'UTC'));
    $lifecycle->syncAccount($accountTwo->fresh());
    Notification::assertNothingSent();
});
