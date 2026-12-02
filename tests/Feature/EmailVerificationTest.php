<?php

use App\Enums\Auth\OtpPurpose;
use App\Models\User;
use App\Notifications\Auth\SendOtpNotification;
use App\Services\Auth\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

it('sends a verification otp to an unverified user', function (): void {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $response = postJson('/api/auth/email/resend', [
        'email' => $user->email,
    ]);

    $response->assertOk()
        ->assertJson([
            'message' => __('auth.verification_otp_sent'),
        ]);

    Notification::assertSentTo($user, SendOtpNotification::class, function (SendOtpNotification $notification): bool {
        return $notification->purpose === OtpPurpose::EMAIL_VERIFICATION
            && strlen($notification->code) === 6;
    });
});

it('invalidates previous unused otps when resending', function (): void {
    Notification::fake();

    $user = User::factory()->unverified()->create();
    $otpService = app(OtpService::class);
    $firstCode = $otpService->generate($user, OtpPurpose::EMAIL_VERIFICATION);

    postJson('/api/auth/email/resend', [
        'email' => $user->email,
    ])->assertOk();

    postJson('/api/auth/email/verify', [
        'email' => $user->email,
        'code' => $firstCode,
    ])->assertUnprocessable();
});

it('returns 400 when resending verification otp to an already verified user', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    postJson('/api/auth/email/resend', [
        'email' => $user->email,
    ])->assertStatus(400)
        ->assertJson([
            'message' => __('auth.email_already_verified'),
        ]);

    Notification::assertNothingSent();
});

it('returns generic success when resending verification otp for an unknown email', function (): void {
    Notification::fake();

    postJson('/api/auth/email/resend', [
        'email' => 'missing@example.com',
    ])->assertOk()
        ->assertJson([
            'message' => __('auth.verification_otp_sent'),
        ]);

    Notification::assertNothingSent();
});

it('verifies a user email with a valid otp and rejects reusing it', function (): void {
    $user = User::factory()->unverified()->create();
    $code = app(OtpService::class)->generate($user, OtpPurpose::EMAIL_VERIFICATION);

    postJson('/api/auth/email/verify', [
        'email' => $user->email,
        'code' => $code,
    ])->assertOk()
        ->assertJson([
            'message' => __('auth.email_verified_successfully'),
        ]);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    // Reusing the same OTP should fail since email is already verified
    postJson('/api/auth/email/verify', [
        'email' => $user->email,
        'code' => $code,
    ])->assertStatus(400);
});

it('rejects an invalid or wrong-purpose otp', function (): void {
    $user = User::factory()->unverified()->create();
    $passwordResetCode = app(OtpService::class)->generate($user, OtpPurpose::PASSWORD_RESET);

    postJson('/api/auth/email/verify', [
        'email' => $user->email,
        'code' => $passwordResetCode,
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.invalid_otp'),
        ]);

    postJson('/api/auth/email/verify', [
        'email' => $user->email,
        'code' => '000000',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.invalid_otp'),
        ]);
});

it('rejects an expired otp', function (): void {
    $user = User::factory()->unverified()->create();
    $code = app(OtpService::class)->generate($user, OtpPurpose::EMAIL_VERIFICATION);

    travel(config('auth.otp.expires_in', 10) + 1)->minutes();

    postJson('/api/auth/email/verify', [
        'email' => $user->email,
        'code' => $code,
    ])->assertUnprocessable()
        ->assertJson([
            'message' => __('auth.otp_expired'),
        ]);
});

it('allows unverified users to login when allow_unverified_login is true', function (): void {
    config()->set('auth.allow_unverified_login', true);

    $user = User::factory()->unverified()->create([
        'password' => 'password123',
    ]);

    postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ])->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user']);
});

it('blocks unverified users from logging in when allow_unverified_login is false', function (): void {
    config()->set('auth.allow_unverified_login', false);

    $user = User::factory()->unverified()->create([
        'password' => 'password123',
    ]);

    postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ])->assertForbidden()
        ->assertJson([
            'message' => __('auth.email_not_verified'),
        ]);

    $user->markEmailAsVerified();

    postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ])->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user']);
});
