<?php

use App\Enums\Auth\UserRole;
use App\Models\OwnerInvitation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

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
    $existing = User::factory()->owner()->create([
        'email' => 'existing@example.com',
    ]);

    $exitCode = artisan('gms:provision-super-admin', [
        '--name' => 'Attempted Elevation',
        '--email' => 'existing@example.com',
        '--password' => 'SecretPass123!',
    ])->run();

    expect($exitCode)->toBe(1);
    expect($existing->fresh()->role)->toBe(UserRole::OWNER);
});

it('does not provision any accounts through DatabaseSeeder and removes the legacy register-admin endpoint', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(0);

    $superAdmin = User::factory()->superAdmin()->create();

    actingAs($superAdmin, 'api')->postJson('/api/auth/register-admin', [
        'name' => 'Legacy Admin',
        'email' => 'legacy@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertNotFound();
});

it('allows only super admin on viewPulse while denying owner user and guest', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $owner = User::factory()->owner()->create();
    $user = User::factory()->create(['role' => UserRole::USER->value]);

    expect(Gate::forUser($superAdmin)->allows('viewPulse'))->toBeTrue()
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
