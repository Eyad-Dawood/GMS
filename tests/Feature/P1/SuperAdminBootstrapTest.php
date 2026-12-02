<?php

use App\Enums\Auth\UserRole;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Notifications\Auth\SendOtpNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('privately provisions a named super admin without printing the password', function (): void {
    $exitCode = artisan('gms:provision-super-admin', [
        '--name' => 'Platform Operator',
        '--email' => 'Operator@Example.com',
        '--password' => 'SecretPass123!',
    ])
        ->expectsOutputToContain('operator@example.com')
        ->doesntExpectOutput('SecretPass123!')
        ->run();

    expect($exitCode)->toBe(0);

    $superAdmin = User::query()->where('email', 'operator@example.com')->first();

    expect($superAdmin)->not->toBeNull()
        ->and($superAdmin->role)->toBe(UserRole::SUPER_ADMIN)
        ->and($superAdmin->gym_id)->toBeNull()
        ->and($superAdmin->hasVerifiedEmail())->toBeTrue();
});

it('refuses to overwrite or elevate an existing account during super admin bootstrap', function (): void {
    $existing = User::factory()->admin()->create([
        'email' => 'existing@example.com',
    ]);

    $exitCode = artisan('gms:provision-super-admin', [
        '--name' => 'Attempted Elevation',
        '--email' => 'existing@example.com',
        '--password' => 'SecretPass123!',
    ])->run();

    expect($exitCode)->toBe(1);
    expect($existing->fresh()->role)->toBe(UserRole::ADMIN);
});

it('does not confer super admin privilege through the demo seeder or starter register-admin endpoint', function (): void {
    Notification::fake();

    $this->seed(DatabaseSeeder::class);

    $seededAdmin = User::query()->where('email', 'admin@example.com')->firstOrFail();
    expect($seededAdmin->role)->toBe(UserRole::ADMIN);

    actingAs($seededAdmin, 'web')
        ->get(route('platform.gyms.index'))
        ->assertForbidden();

    actingAs($seededAdmin, 'web')
        ->get(route('platform.invitations.index'))
        ->assertForbidden();

    config()->set('auth.allow_unverified_login', true);
    $tokenResponse = actingAs($seededAdmin, 'api')->postJson('/api/auth/register-admin', [
        'name' => 'API Admin One',
        'email' => 'apiadmin1@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);
    $tokenResponse->assertCreated()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user'])
        ->assertJsonPath('user.role', UserRole::ADMIN->value);

    config()->set('auth.allow_unverified_login', false);
    $envelopeResponse = actingAs($seededAdmin, 'api')->postJson('/api/auth/register-admin', [
        'name' => 'API Admin Two',
        'email' => 'apiadmin2@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);
    $envelopeResponse->assertCreated()
        ->assertJsonPath('data.role', UserRole::ADMIN->value)
        ->assertJsonMissingPath('access_token');

    $createdApiAdmin = User::query()->where('email', 'apiadmin1@example.com')->firstOrFail();
    actingAs($createdApiAdmin, 'web')
        ->get(route('platform.gyms.index'))
        ->assertForbidden();
    Notification::assertSentTo($createdApiAdmin, SendOtpNotification::class);
});

it('allows super admin and starter admin on viewPulse while denying owner user and guest', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->owner()->create();
    $user = User::factory()->create(['role' => UserRole::USER->value]);

    expect(Gate::forUser($superAdmin)->allows('viewPulse'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewPulse'))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('viewPulse'))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewPulse'))->toBeFalse()
        ->and(Gate::allows('viewPulse'))->toBeFalse();
});

it('redirects super admin to platform gyms and owner to owner dashboard on web login', function (): void {
    $superAdmin = User::factory()->superAdmin()->create(['password' => 'password123']);
    $owner = User::factory()->owner()->create(['password' => 'password123']);

    post(route('login.attempt'), [
        'email' => $superAdmin->email,
        'password' => 'password123',
    ])->assertRedirect(route('platform.gyms.index'));

    auth('web')->logout();

    post(route('login.attempt'), [
        'email' => $owner->email,
        'password' => 'password123',
    ])->assertRedirect(route('owner.dashboard'));
});

it('normalizes persisted emails on User and OwnerInvitation without raw lowercase SQL queries', function (): void {
    $user = User::factory()->create(['email' => '  Mixed.User@Example.COM  ']);
    $invitation = OwnerInvitation::factory()->create(['email' => '  Mixed.Invite@Example.COM  ']);

    expect($user->email)->toBe('mixed.user@example.com')
        ->and($invitation->email)->toBe('mixed.invite@example.com')
        ->and(User::query()->where('email', 'mixed.user@example.com')->exists())->toBeTrue()
        ->and(OwnerInvitation::query()->where('email', 'mixed.invite@example.com')->exists())->toBeTrue();
});
