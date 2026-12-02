<?php

use App\Enums\Auth\UserRole;
use App\Models\User;
use App\Notifications\Auth\SendOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('registers an admin user and returns the expected resource shape', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create();

    $response = actingAs($admin, 'api')->postJson('/api/auth/register-admin', [
        'name' => 'New Admin',
        'email' => 'newadmin@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.email', 'newadmin@example.com')
        ->assertJsonPath('user.role', UserRole::ADMIN->value)
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user']);
});

it('returns data envelope without token when allow_unverified_login is false', function (): void {
    Notification::fake();
    config()->set('auth.allow_unverified_login', false);

    $admin = User::factory()->admin()->create();

    $response = actingAs($admin, 'api')->postJson('/api/auth/register-admin', [
        'name' => 'Pending Admin',
        'email' => 'pendingadmin@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', __('auth.verification_otp_sent'))
        ->assertJsonPath('data.email', 'pendingadmin@example.com')
        ->assertJsonPath('data.role', UserRole::ADMIN->value)
        ->assertJsonMissingPath('access_token')
        ->assertJsonMissingPath('user');

    $created = User::where('email', 'pendingadmin@example.com')->firstOrFail();
    Notification::assertSentTo($created, SendOtpNotification::class);
});

it('forbids non-admin users from registering an admin', function (): void {
    $nonAdmin = User::factory()->create(['role' => UserRole::USER->value]);

    actingAs($nonAdmin, 'api')
        ->postJson('/api/auth/register-admin', [
            'name' => 'Blocked Admin',
            'email' => 'blocked@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
        ->assertForbidden()
        ->assertJson([
            'message' => __('auth.unauthorized_access'),
            'errors' => [__('auth.unauthorized_access')],
        ]);
});
