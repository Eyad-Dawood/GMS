<?php

use App\Enums\Auth\OtpPurpose;
use App\Models\User;
use App\Notifications\Auth\SendOtpNotification;
use App\Services\Auth\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

it('sends a password reset otp to an existing user', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $response = postJson('/api/auth/password/forgot', [
        'email' => $user->email,
    ]);

    $response->assertOk()
        ->assertJson([
            'message' => __('auth.password_reset_otp_sent'),
        ]);

    Notification::assertSentTo($user, SendOtpNotification::class, function (SendOtpNotification $notification): bool {
        return $notification->purpose === OtpPurpose::PASSWORD_RESET
            && strlen($notification->code) === 6;
    });
});

it('invalidates previous unused password reset otps when requesting a new one', function (): void {
    Notification::fake();

    $user = User::factory()->create();
    $firstCode = app(OtpService::class)->generate($user, OtpPurpose::PASSWORD_RESET);

    postJson('/api/auth/password/forgot', [
        'email' => $user->email,
    ])->assertOk();

    postJson('/api/auth/password/reset', [
        'email' => $user->email,
        'code' => $firstCode,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.invalid_otp'),
        ]);
});

it('returns generic success when requesting password reset otp for an unknown email', function (): void {
    Notification::fake();

    postJson('/api/auth/password/forgot', [
        'email' => 'missing@example.com',
    ])->assertOk()
        ->assertJson([
            'message' => __('auth.password_reset_otp_sent'),
        ]);

    Notification::assertNothingSent();
});

it('resets a user password with a valid otp and rejects reusing it', function (): void {
    $user = User::factory()->create([
        'password' => 'old-password-123',
    ]);
    $code = app(OtpService::class)->generate($user, OtpPurpose::PASSWORD_RESET);

    postJson('/api/auth/password/reset', [
        'email' => $user->email,
        'code' => $code,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertOk()
        ->assertJson([
            'message' => __('auth.password_reset_successfully'),
        ]);

    $freshUser = $user->fresh();
    expect(Hash::check('new-password-123', $freshUser->password))->toBeTrue()
        ->and(Hash::check('old-password-123', $freshUser->password))->toBeFalse();

    postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'new-password-123',
    ])->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user']);

    // Reusing the same OTP should fail
    postJson('/api/auth/password/reset', [
        'email' => $user->email,
        'code' => $code,
        'password' => 'another-password-123',
        'password_confirmation' => 'another-password-123',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.invalid_otp'),
        ]);
});

it('rejects an invalid or wrong-purpose otp when resetting password', function (): void {
    $user = User::factory()->create();
    $verificationCode = app(OtpService::class)->generate($user, OtpPurpose::EMAIL_VERIFICATION);

    postJson('/api/auth/password/reset', [
        'email' => $user->email,
        'code' => $verificationCode,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.invalid_otp'),
        ]);

    postJson('/api/auth/password/reset', [
        'email' => $user->email,
        'code' => '000000',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.invalid_otp'),
        ]);
});

it('rejects an expired otp when resetting password', function (): void {
    $user = User::factory()->create();
    $code = app(OtpService::class)->generate($user, OtpPurpose::PASSWORD_RESET);

    travel(config('auth.otp.expires_in', 10) + 1)->minutes();

    postJson('/api/auth/password/reset', [
        'email' => $user->email,
        'code' => $code,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.otp_expired'),
        ]);
});

it('rejects resetting password for an unknown email', function (): void {
    postJson('/api/auth/password/reset', [
        'email' => 'missing@example.com',
        'code' => '123456',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.invalid_otp'),
        ]);
});

it('validates password reset request inputs', function (): void {
    postJson('/api/auth/password/forgot', [
        'email' => 'not-an-email',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    postJson('/api/auth/password/reset', [
        'email' => 'not-an-email',
        'code' => '123',
        'password' => 'short',
        'password_confirmation' => 'mismatch',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'code', 'password']);
});

it('returns localized arabic messages for password reset endpoints', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    postJson('/api/auth/password/forgot', [
        'email' => $user->email,
    ], ['Accept-Language' => 'ar'])
        ->assertOk()
        ->assertJson([
            'message' => __('auth.password_reset_otp_sent', [], 'ar'),
        ]);
});
