<?php

use App\DTOs\Onboarding\AcceptOwnerInvitationData;
use App\Enums\Auth\OtpPurpose;
use App\Enums\Auth\UserRole;
use App\Enums\Billing\SubscriptionTier;
use App\Enums\Onboarding\OwnerInvitationStatus;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Notifications\Auth\SendOtpNotification;
use App\Notifications\Onboarding\OwnerInvitationNotification;
use App\Services\Gym\GymSlugService;
use App\Services\Onboarding\GymOnboardingService;
use App\Services\Onboarding\OwnerInvitationService;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

function extractTokenFromNotificationUrl(string $acceptUrl): string
{
    $path = parse_url($acceptUrl, PHP_URL_PATH) ?? '';
    $segments = explode('/', trim($path, '/'));

    return (string) end($segments);
}

function captureIssuedInvitationToken(User $superAdmin, string $email, string $gymName): array
{
    $capturedUrl = null;
    $capturedNotification = null;

    Notification::fake();

    actingAs($superAdmin, 'web')
        ->post(route('platform.invitations.store'), [
            'email' => $email,
            'gym_name' => $gymName,
        ])
        ->assertRedirect(route('platform.invitations.index'));

    Notification::assertSentOnDemand(
        OwnerInvitationNotification::class,
        function (OwnerInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$capturedUrl, &$capturedNotification): bool {
            if (($notifiable->routes['mail'] ?? null) !== mb_strtolower($email)) {
                return false;
            }

            $capturedUrl = $notification->acceptUrl;
            $capturedNotification = $notification;

            return $channels === ['mail'];
        }
    );

    $invitation = OwnerInvitation::query()->latest('id')->firstOrFail();

    return [
        'invitation' => $invitation,
        'token' => extractTokenFromNotificationUrl((string) $capturedUrl),
        'notification' => $capturedNotification,
    ];
}

it('forbids non-super-admin actors from viewing issuing or reissuing invitations', function (): void {
    Notification::fake();

    $owner = User::factory()->owner()->create();
    $user = User::factory()->create(['role' => UserRole::USER->value]);
    $invitation = OwnerInvitation::factory()->create();

    foreach ([$owner, $user] as $actor) {
        actingAs($actor, 'web')->get(route('platform.invitations.index'))->assertForbidden();
        actingAs($actor, 'web')->post(route('platform.invitations.store'), [
            'email' => 'new@example.com',
            'gym_name' => 'Forbidden Gym',
        ])->assertForbidden();
        actingAs($actor, 'web')->post(route('platform.invitations.reissue', $invitation))->assertForbidden();
    }

    expect(OwnerInvitation::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

it('issues an invitation without starting a trial and refuses existing account emails at issue', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    User::factory()->create(['email' => 'taken@example.com']);

    Notification::fake();

    actingAs($superAdmin, 'web')
        ->from(route('platform.invitations.index'))
        ->post(route('platform.invitations.store'), [
            'email' => 'Taken@Example.com',
            'gym_name' => 'Conflict Gym',
        ])
        ->assertRedirect(route('platform.invitations.index'))
        ->assertSessionHasErrors('email');

    expect(OwnerInvitation::query()->count())->toBe(0);
    Notification::assertNothingSent();

    $issued = captureIssuedInvitationToken($superAdmin, 'fresh-owner@example.com', 'Iron Haven');

    expect($issued['invitation']->status)->toBe(OwnerInvitationStatus::PENDING)
        ->and(BillingAccount::query()->count())->toBe(0)
        ->and(Gym::query()->count())->toBe(0);

    actingAs($superAdmin, 'web')
        ->get(route('platform.invitations.index'))
        ->assertOk()
        ->assertSee(__('billing.no_trial_started'))
        ->assertDontSee($issued['token']);
});

it('enforces the exact 48-hour expiry boundary and invalidates superseded links on reissue', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();

    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC'));
    $first = captureIssuedInvitationToken($superAdmin, 'owner-expiry@example.com', 'Clockwork Gym');

    $this->travelTo(CarbonImmutable::parse('2026-06-03 09:59:59', 'UTC'));
    get(route('onboarding.invitations.show', ['token' => $first['token']]))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-06-03 10:00:00', 'UTC'));
    get(route('onboarding.invitations.show', ['token' => $first['token']]))->assertStatus(410);
    post(route('onboarding.invitations.store', ['token' => $first['token']]), [
        'gym_name' => 'Clockwork Gym',
        'owner_name' => 'Late Owner',
        'password' => 'SecretPass123!',
        'password_confirmation' => 'SecretPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertStatus(410);

    expect(Gym::query()->count())->toBe(0)
        ->and(BillingAccount::query()->count())->toBe(0);

    Notification::fake();
    $reissuedUrl = null;
    actingAs($superAdmin, 'web')
        ->post(route('platform.invitations.reissue', $first['invitation']))
        ->assertRedirect(route('platform.invitations.index'));

    Notification::assertSentOnDemand(
        OwnerInvitationNotification::class,
        function (OwnerInvitationNotification $notification) use (&$reissuedUrl): bool {
            $reissuedUrl = $notification->acceptUrl;

            return true;
        }
    );

    $secondToken = extractTokenFromNotificationUrl((string) $reissuedUrl);

    expect($first['invitation']->fresh()->status)->toBe(OwnerInvitationStatus::SUPERSEDED);

    get(route('onboarding.invitations.show', ['token' => $first['token']]))->assertStatus(410);
    post(route('onboarding.invitations.store', ['token' => $first['token']]), [
        'gym_name' => 'Clockwork Gym',
        'owner_name' => 'Superseded Owner',
        'password' => 'SecretPass123!',
        'password_confirmation' => 'SecretPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertStatus(410);

    get(route('onboarding.invitations.show', ['token' => $secondToken]))->assertOk();
});

it('provisions each tier with exact PRD entitlements and 336-hour local trial display across a DST transition', function (
    SubscriptionTier $tier,
    ?int $expectedMembers,
    ?int $expectedTrainers,
    ?int $expectedLocations,
): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $email = "tier-{$tier->value}@example.com";

    $this->travelTo(CarbonImmutable::parse('2026-03-01 12:00:00', 'UTC'));
    $issued = captureIssuedInvitationToken($superAdmin, $email, "Gym {$tier->value}");

    $response = post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => "Gym {$tier->value}",
        'owner_name' => "Owner {$tier->value}",
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => $tier->value,
        'timezone' => 'America/New_York',
    ]);

    $gym = Gym::query()->with('billingAccount')->firstOrFail();
    $owner = User::query()->where('email', $email)->firstOrFail();

    $response->assertRedirect(route('owner.gyms.show', $gym));

    expect(Gym::query()->count())->toBe(1)
        ->and(BillingAccount::query()->count())->toBe(1)
        ->and($owner->role)->toBe(UserRole::OWNER)
        ->and($owner->gym_id)->toBe($gym->id)
        ->and($gym->subscriptionTier())->toBe($tier)
        ->and($gym->entitlements())->toBe([
            'max_active_members' => $expectedMembers,
            'max_trainers' => $expectedTrainers,
            'max_locations' => $expectedLocations,
        ])
        ->and($gym->trialStartsAtUtc()->format('Y-m-d H:i:s'))->toBe('2026-03-01 12:00:00')
        ->and($gym->trialEndsAtUtc()->format('Y-m-d H:i:s'))->toBe('2026-03-15 12:00:00')
        ->and($gym->trialStartsAtUtc()->diffInHours($gym->trialEndsAtUtc()))->toBe(336.0)
        // America/New_York crosses spring-forward DST on 2026-03-08: -05:00 -> -04:00
        ->and($gym->trialStartsAtLocal()->format('Y-m-d H:i:s T'))->toBe('2026-03-01 07:00:00 EST')
        ->and($gym->trialEndsAtLocal()->format('Y-m-d H:i:s T'))->toBe('2026-03-15 08:00:00 EDT');

    get(route('owner.gyms.show', $gym))
        ->assertOk()
        ->assertSee('2026-03-15 08:00:00 EDT')
        ->assertSee($tier->label());
})->with([
    'starter' => [SubscriptionTier::STARTER, 150, 3, 1],
    'growth' => [SubscriptionTier::GROWTH, 500, 10, 1],
    'enterprise' => [SubscriptionTier::ENTERPRISE, null, null, null],
]);

it('refuses acceptance if the invited email was registered before acceptance', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $issued = captureIssuedInvitationToken($superAdmin, 'race-conflict@example.com', 'Conflict Club');

    User::factory()->create(['email' => 'race-conflict@example.com']);

    get(route('onboarding.invitations.show', ['token' => $issued['token']]))->assertStatus(409);

    post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => 'Conflict Club',
        'owner_name' => 'Late Owner',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::GROWTH->value,
        'timezone' => 'UTC',
    ])->assertStatus(409);

    expect(Gym::query()->count())->toBe(0)
        ->and(BillingAccount::query()->count())->toBe(0)
        ->and(User::query()->where('role', UserRole::OWNER->value)->count())->toBe(0);
});

it('allows authenticated replay by the accepting owner and hides accepted outcomes from unauthenticated or other visitors', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $issued = captureIssuedInvitationToken($superAdmin, 'replay-owner@example.com', 'Replay Fit');

    post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => 'Replay Fit',
        'owner_name' => 'Replay Owner',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertRedirect();

    $gym = Gym::query()->firstOrFail();

    get(route('onboarding.invitations.show', ['token' => $issued['token']]))
        ->assertRedirect(route('owner.gyms.show', $gym));

    post(route('onboarding.invitations.store', ['token' => $issued['token']]))
        ->assertRedirect(route('owner.gyms.show', $gym));

    expect(Gym::query()->count())->toBe(1)
        ->and(BillingAccount::query()->count())->toBe(1);

    auth('web')->logout();

    get(route('onboarding.invitations.show', ['token' => $issued['token']]))
        ->assertStatus(410)
        ->assertDontSee('Replay Fit')
        ->assertDontSee('replay-owner@example.com');

    post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => 'Tamper Gym',
        'owner_name' => 'Stranger',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::ENTERPRISE->value,
        'timezone' => 'UTC',
    ])->assertStatus(410)
        ->assertDontSee('Replay Fit');

    $otherOwner = User::factory()->owner()->create();
    actingAs($otherOwner, 'web')
        ->get(route('onboarding.invitations.show', ['token' => $issued['token']]))
        ->assertStatus(410)
        ->assertDontSee('Replay Fit');
});

it('produces a single result on competing acceptance attempts and leaves zero partial records on failure', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $issued = captureIssuedInvitationToken($superAdmin, 'single-use@example.com', 'Atomic Gym');

    $service = app(GymOnboardingService::class);
    $payload = AcceptOwnerInvitationData::fromArray([
        'gym_name' => 'Atomic Gym',
        'owner_name' => 'Atomic Owner',
        'password' => 'StrongPass123!',
        'tier' => SubscriptionTier::GROWTH->value,
        'timezone' => 'UTC',
    ]);

    expect($payload->__debugInfo()['password'])->toBe('[REDACTED]');

    $firstResult = $service->accept($issued['token'], $payload);

    expect($firstResult->replayed)->toBeFalse()
        ->and(fn () => $service->accept($issued['token'], $payload))
        ->toThrow(BusinessException::class);

    expect(Gym::query()->count())->toBe(1)
        ->and(BillingAccount::query()->count())->toBe(1)
        ->and(User::query()->where('email', 'single-use@example.com')->count())->toBe(1);

    // Partial failure rollback check
    $rollbackIssued = captureIssuedInvitationToken($superAdmin, 'rollback@example.com', 'Rollback Gym');

    Gym::creating(function () {
        throw new RuntimeException('Simulated persistence failure mid-onboarding');
    });

    try {
        expect(fn () => $service->accept(
            $rollbackIssued['token'],
            new AcceptOwnerInvitationData(
                gymName: 'Rollback Gym',
                ownerName: 'Rollback Owner',
                password: 'StrongPass123!',
                tier: SubscriptionTier::STARTER,
                timezone: 'UTC',
            )
        ))->toThrow(RuntimeException::class);
    } finally {
        Gym::flushEventListeners();
    }

    expect(Gym::query()->where('name', 'Rollback Gym')->exists())->toBeFalse()
        ->and(BillingAccount::query()->where('name', 'Rollback Gym')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'rollback@example.com')->exists())->toBeFalse()
        ->and($rollbackIssued['invitation']->fresh()->status)->toBe(OwnerInvitationStatus::PENDING);
});

it('propagates ValidationException for registered email conflicts and BusinessException statuses through the centralized handler', function (): void {
    Notification::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $nonSuperAdmin = User::factory()->owner()->create();
    User::factory()->create(['email' => 'taken-service@example.com']);

    $service = app(OwnerInvitationService::class);

    expect(fn () => $service->issue($nonSuperAdmin, 'any@example.com', 'Unauthorized Gym'))
        ->toThrow(BusinessException::class);

    expect(fn () => $service->issue($superAdmin, 'taken-service@example.com', 'Conflict Gym'))
        ->toThrow(ValidationException::class);

    // Reissuing an already-accepted invitation propagates BusinessException (409) without turning it into an email error.
    $acceptedInvitation = OwnerInvitation::factory()->create([
        'invited_by_user_id' => $superAdmin->id,
        'status' => OwnerInvitationStatus::ACCEPTED,
        'accepted_at' => now()->utc(),
    ]);

    $acceptedReissue = actingAs($superAdmin, 'web')
        ->from(route('platform.invitations.index'))
        ->post(route('platform.invitations.reissue', $acceptedInvitation));

    $acceptedReissue->assertStatus(409)
        ->assertSee(__('onboarding.invitation_already_accepted'));

    // Reissuing a pending invitation whose email became registered redirects back with an email ValidationException.
    $pendingInvitation = OwnerInvitation::factory()->create([
        'invited_by_user_id' => $superAdmin->id,
        'email' => 'later-registered@example.com',
        'status' => OwnerInvitationStatus::PENDING,
    ]);
    User::factory()->create(['email' => 'later-registered@example.com']);

    actingAs($superAdmin, 'web')
        ->from(route('platform.invitations.index'))
        ->post(route('platform.invitations.reissue', $pendingInvitation))
        ->assertRedirect(route('platform.invitations.index'))
        ->assertSessionHasErrors('email');

    // Unknown invitation token renders 404 via the centralized handler.
    get(route('onboarding.invitations.show', ['token' => 'nonexistent-token']))
        ->assertNotFound();
});

it('uses the configured BusinessSettings owner invitation expiry hours without rebuilding', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();

    $settings = app(BusinessSettings::class);
    $settings->owner_invitation_expiry_hours = 12;
    $settings->save();

    actingAs($superAdmin, 'web')
        ->get(route('platform.invitations.index'))
        ->assertOk()
        ->assertSee('12 hours');

    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC'));
    $issued = captureIssuedInvitationToken($superAdmin, 'custom-expiry@example.com', 'Custom Expiry Gym');

    $this->travelTo(CarbonImmutable::parse('2026-06-01 21:59:59', 'UTC'));
    get(route('onboarding.invitations.show', ['token' => $issued['token']]))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-06-01 22:00:00', 'UTC'));
    get(route('onboarding.invitations.show', ['token' => $issued['token']]))->assertStatus(410);
});

it('resolves queued notification retry defaults and per-notification overrides from config', function (): void {
    $defaultInvite = new OwnerInvitationNotification(
        invitationId: 1,
        gymName: 'Default Gym',
        acceptUrl: 'https://example.test/invitations/token',
        expiresAtUtc: CarbonImmutable::parse('2026-06-03 10:00:00', 'UTC'),
    );
    $defaultOtp = new SendOtpNotification('123456', OtpPurpose::EMAIL_VERIFICATION);

    expect($defaultInvite->tries)->toBe(3)
        ->and($defaultInvite->backoff)->toBe(1)
        ->and($defaultOtp->tries)->toBe(3)
        ->and($defaultOtp->backoff)->toBe(1);

    config()->set('notifications.tries', 4);
    config()->set('notifications.backoff', 2);
    config()->set('notifications.notifications', [
        OwnerInvitationNotification::class => [
            'tries' => 6,
            'backoff' => [5, 15],
        ],
    ]);

    $overriddenInvite = new OwnerInvitationNotification(
        invitationId: 2,
        gymName: 'Override Gym',
        acceptUrl: 'https://example.test/invitations/token-2',
        expiresAtUtc: CarbonImmutable::parse('2026-06-03 10:00:00', 'UTC'),
    );
    $customDefaultOtp = new SendOtpNotification('654321', OtpPurpose::PASSWORD_RESET);
    $queuedInvite = new SendQueuedNotifications(new AnonymousNotifiable, $overriddenInvite);

    expect($overriddenInvite->tries)->toBe(6)
        ->and($overriddenInvite->backoff)->toBe([5, 15])
        ->and($queuedInvite->tries)->toBe(6)
        ->and($queuedInvite->backoff())->toBe([5, 15])
        ->and($customDefaultOtp->tries)->toBe(4)
        ->and($customDefaultOtp->backoff)->toBe(2);
});

it('hashes onboarding tokens using the configured auth.tokens.hash_algo algorithm', function (): void {
    config()->set('auth.tokens.hash_algo', 'sha3-256');

    $superAdmin = User::factory()->superAdmin()->create();
    $issued = captureIssuedInvitationToken($superAdmin, 'sha3-owner@example.com', 'Hash Algo Gym');

    expect($issued['invitation']->token_hash)
        ->toBe(hash('sha3-256', $issued['token']));

    get(route('onboarding.invitations.show', ['token' => $issued['token']]))->assertOk();

    post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => 'Hash Algo Gym',
        'owner_name' => 'Hash Owner',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertRedirect();
});

it('uses the configured BusinessSettings gym trial duration hours during onboarding', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();

    $settings = app(BusinessSettings::class);
    $settings->gym_trial_duration_hours = 168;
    $settings->save();

    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC'));
    $issued = captureIssuedInvitationToken($superAdmin, 'custom-trial@example.com', 'Custom Trial Gym');

    get(route('onboarding.invitations.show', ['token' => $issued['token']]))
        ->assertOk()
        ->assertSee('168-hour');

    post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => 'Custom Trial Gym',
        'owner_name' => 'Custom Trial Owner',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertRedirect();

    $gym = Gym::query()->with('billingAccount')->where('name', 'Custom Trial Gym')->firstOrFail();

    expect($gym->trialDurationHours())->toBe(168)
        ->and($gym->trialEndsAtUtc()->format('Y-m-d H:i:s'))->toBe('2026-06-08 10:00:00');

    get(route('owner.gyms.show', $gym))
        ->assertOk()
        ->assertSee('Trial Window (168 Hours)');
});

it('uses the configured BusinessSettings subscription tier entitlement limits across onboarding and the owner workspace', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();

    $settings = app(BusinessSettings::class);
    $settings->starter_max_active_members = 250;
    $settings->starter_max_trainers = null;
    $settings->starter_max_locations = 2;
    $settings->growth_max_active_members = 750;
    $settings->enterprise_max_locations = 4;
    $settings->save();

    expect($settings->entitlementsFor(SubscriptionTier::STARTER))->toBe([
        'max_active_members' => 250,
        'max_trainers' => null,
        'max_locations' => 2,
    ])
        ->and($settings->entitlementsFor(SubscriptionTier::GROWTH))->toBe([
            'max_active_members' => 750,
            'max_trainers' => 10,
            'max_locations' => 1,
        ])
        ->and($settings->entitlementsFor(SubscriptionTier::ENTERPRISE))->toBe([
            'max_active_members' => null,
            'max_trainers' => null,
            'max_locations' => 4,
        ]);

    $issued = captureIssuedInvitationToken($superAdmin, 'custom-tier-limits@example.com', 'Custom Limits Gym');

    get(route('onboarding.invitations.show', ['token' => $issued['token']]))
        ->assertOk()
        ->assertSee('250 active members')
        ->assertSee('2 locations')
        ->assertSee('750 active members');

    post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => 'Custom Limits Gym',
        'owner_name' => 'Custom Limits Owner',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertRedirect();

    $gym = Gym::query()->with('billingAccount')->where('name', 'Custom Limits Gym')->firstOrFail();

    expect($gym->entitlements())->toBe([
        'max_active_members' => 250,
        'max_trainers' => null,
        'max_locations' => 2,
    ]);

    get(route('owner.gyms.show', $gym))
        ->assertOk()
        ->assertSee('250')
        ->assertSee(__('billing.unlimited'))
        ->assertSee('2');
});

it('recovers from real database gym slug collisions via savepoints and respects the 255-character slug bound', function (): void {
    Gym::factory()->create([
        'name' => 'PowerFit Gym',
        'slug' => 'powerfit-gym',
    ]);

    $superAdmin = User::factory()->superAdmin()->create();
    $issued = captureIssuedInvitationToken($superAdmin, 'slug-collision@example.com', 'PowerFit Gym');

    post(route('onboarding.invitations.store', ['token' => $issued['token']]), [
        'gym_name' => 'PowerFit Gym',
        'owner_name' => 'Collision Owner',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertRedirect();

    $createdGym = Gym::query()
        ->where('slug', '!=', 'powerfit-gym')
        ->firstOrFail();

    expect($createdGym->slug)->toMatch('/^powerfit-gym-[a-z0-9]{6}$/')
        ->and(Gym::query()->count())->toBe(2)
        ->and(User::query()->where('email', 'slug-collision@example.com')->exists())->toBeTrue();

    // 255-character gym name collision still truncates safely to <= 255 chars on retry.
    $longName = str_repeat('a', 255);
    Gym::factory()->create([
        'name' => $longName,
        'slug' => $longName,
    ]);

    $longIssued = captureIssuedInvitationToken($superAdmin, 'long-slug@example.com', $longName);

    post(route('onboarding.invitations.store', ['token' => $longIssued['token']]), [
        'gym_name' => $longName,
        'owner_name' => 'Long Slug Owner',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'tier' => SubscriptionTier::STARTER->value,
        'timezone' => 'UTC',
    ])->assertRedirect();

    $longCreatedGym = Gym::query()
        ->whereNotIn('slug', ['powerfit-gym', $createdGym->slug, $longName])
        ->firstOrFail();

    expect(strlen($longCreatedGym->slug))->toBe(255)
        ->and($longCreatedGym->slug)->toMatch('/^a{248}-[a-z0-9]{6}$/');
});

it('stops after five slug attempts, rolls back the transaction, and preserves the underlying database cause', function (): void {
    Gym::factory()->create(['name' => 'Collide Gym', 'slug' => 'collide-gym']);
    Gym::factory()->create(['name' => 'Collide Gym', 'slug' => 'collide-gym-fixed1']);

    $superAdmin = User::factory()->superAdmin()->create();
    $issued = captureIssuedInvitationToken($superAdmin, 'exhausted-slug@example.com', 'Collide Gym');

    $slugService = new class extends GymSlugService
    {
        public int $suffixAttempts = 0;

        protected function generateSlugSuffix(): string
        {
            $this->suffixAttempts++;

            return 'fixed1';
        }
    };

    $service = new GymOnboardingService(
        app(OwnerInvitationService::class),
        app(BusinessSettings::class),
        $slugService,
    );

    $thrown = null;

    try {
        $service->accept($issued['token'], new AcceptOwnerInvitationData(
            gymName: 'Collide Gym',
            ownerName: 'Exhausted Owner',
            password: 'StrongPass123!',
            tier: SubscriptionTier::STARTER,
            timezone: 'UTC',
        ));
    } catch (BusinessException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->toBeInstanceOf(BusinessException::class)
        ->and($thrown->getStatusCode())->toBe(409)
        ->and($thrown->getMessage())->toBe(__('gym.slug_conflict'))
        ->and($thrown->getPrevious())->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and($slugService->suffixAttempts)->toBe(4) // attempt 1 uses base slug; attempts 2..5 generate suffixes
        ->and(Gym::query()->count())->toBe(2)
        ->and(BillingAccount::query()->count())->toBe(2)
        ->and(User::query()->where('email', 'exhausted-slug@example.com')->exists())->toBeFalse()
        ->and($issued['invitation']->fresh()->status)->toBe(OwnerInvitationStatus::PENDING);
});

it('attributes real database user email collisions without masking non-slug database constraint errors', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $service = app(GymOnboardingService::class);

    // 1. Real DB unique violation on users.email maps to email_already_registered (409) with preserved previous exception.
    $emailRaceIssued = captureIssuedInvitationToken($superAdmin, 'mid-race@example.com', 'Email Race Gym');
    $injectedConflict = false;

    User::creating(function () use (&$injectedConflict): void {
        if ($injectedConflict) {
            return;
        }

        $injectedConflict = true;

        User::query()->insert([
            'name' => 'Concurrent User',
            'email' => 'mid-race@example.com',
            'password' => 'hashed-secret',
            'role' => UserRole::USER->value,
            'created_at' => now()->utc(),
            'updated_at' => now()->utc(),
        ]);
    });

    $emailException = null;

    try {
        $service->accept($emailRaceIssued['token'], new AcceptOwnerInvitationData(
            gymName: 'Email Race Gym',
            ownerName: 'Race Owner',
            password: 'StrongPass123!',
            tier: SubscriptionTier::STARTER,
            timezone: 'UTC',
        ));
    } catch (BusinessException $exception) {
        $emailException = $exception;
    } finally {
        User::flushEventListeners();
    }

    expect($emailException)->toBeInstanceOf(BusinessException::class)
        ->and($emailException->getStatusCode())->toBe(409)
        ->and($emailException->getMessage())->toBe(__('onboarding.email_already_registered'))
        ->and($emailException->getPrevious())->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and(Gym::query()->where('name', 'Email Race Gym')->exists())->toBeFalse()
        ->and(BillingAccount::query()->where('name', 'Email Race Gym')->exists())->toBeFalse()
        ->and($emailRaceIssued['invitation']->fresh()->status)->toBe(OwnerInvitationStatus::PENDING);

    // 2. Real DB unique violation on a non-slug gym column (gyms.id) is neither retried nor misreported as email conflict.
    $existingGym = Gym::factory()->create(['slug' => 'existing-pk-gym']);
    $pkRaceIssued = captureIssuedInvitationToken($superAdmin, 'pk-race@example.com', 'Unique PK Gym');
    $gymCreateAttempts = 0;

    Gym::creating(function (Gym $gym) use ($existingGym, &$gymCreateAttempts): void {
        $gymCreateAttempts++;
        $gym->id = $existingGym->id;
    });

    try {
        expect(fn () => $service->accept($pkRaceIssued['token'], new AcceptOwnerInvitationData(
            gymName: 'Unique PK Gym',
            ownerName: 'PK Owner',
            password: 'StrongPass123!',
            tier: SubscriptionTier::STARTER,
            timezone: 'UTC',
        )))->toThrow(UniqueConstraintViolationException::class);
    } finally {
        Gym::flushEventListeners();
    }

    expect($gymCreateAttempts)->toBe(1)
        ->and(Gym::query()->where('name', 'Unique PK Gym')->exists())->toBeFalse()
        ->and(BillingAccount::query()->where('name', 'Unique PK Gym')->exists())->toBeFalse()
        ->and($pkRaceIssued['invitation']->fresh()->status)->toBe(OwnerInvitationStatus::PENDING);
});
