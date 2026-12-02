<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
});

it('throttles sensitive endpoints using the centralized sensitive limit', function (): void {
    $user = User::factory()->create([
        'password' => 'password123',
    ]);

    $limit = (int) config('rate_limiting.limiters.sensitive');

    for ($i = 0; $i < $limit; $i++) {
        postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(401)
            ->assertHeader('X-RateLimit-Limit', (string) $limit);
    }

    postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJson([
            'message' => __('http-statuses.429'),
            'errors' => [__('http-statuses.429')],
        ]);
});

it('throttles otp resend endpoints using the centralized otp_resend limit', function (): void {
    Notification::fake();

    $user = User::factory()->unverified()->create();
    $limit = (int) config('rate_limiting.limiters.otp_resend');

    for ($i = 0; $i < $limit; $i++) {
        postJson('/api/auth/email/resend', [
            'email' => $user->email,
        ])->assertOk()
            ->assertHeader('X-RateLimit-Limit', (string) $limit);
    }

    postJson('/api/auth/email/resend', [
        'email' => $user->email,
    ])->assertStatus(429)
        ->assertJson([
            'message' => __('http-statuses.429'),
            'errors' => [__('http-statuses.429')],
        ]);
});

it('throttles general api endpoints using the centralized api limit', function (): void {
    config()->set('rate_limiting.limiters.api', 2);

    $user = User::factory()->create();

    actingAs($user, 'api')
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit', '2');

    actingAs($user, 'api')
        ->getJson('/api/auth/me')
        ->assertOk();

    actingAs($user, 'api')
        ->getJson('/api/auth/me')
        ->assertStatus(429)
        ->assertJson([
            'message' => __('http-statuses.429'),
            'errors' => [__('http-statuses.429')],
        ]);
});

it('throttles health endpoint independently of the general api limit', function (): void {
    config()->set('rate_limiting.limiters.api', 1);
    config()->set('rate_limiting.limiters.health', 3);

    for ($i = 0; $i < 3; $i++) {
        getJson('/api/health')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '3');
    }

    getJson('/api/health')->assertStatus(429);
});

it('disables rate limiting when the master switch is off', function (): void {
    config()->set('rate_limiting.enabled', false);
    config()->set('rate_limiting.limiters.sensitive', 1);

    $user = User::factory()->create([
        'password' => 'password123',
    ]);

    for ($i = 0; $i < 3; $i++) {
        postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(401);
    }
});

it('returns localized 429 messages based on Accept-Language header', function (): void {
    config()->set('rate_limiting.limiters.sensitive', 1);

    postJson('/api/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(401);

    postJson('/api/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
    ], ['Accept-Language' => 'ar'])
        ->assertStatus(429)
        ->assertJson([
            'message' => __('http-statuses.429', [], 'ar'),
            'errors' => [__('http-statuses.429', [], 'ar')],
        ]);
});
