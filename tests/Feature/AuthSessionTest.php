<?php

use App\Enums\Auth\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

uses(RefreshDatabase::class);

it('returns standardized message and errors envelope on invalid login credentials', function (): void {
    $user = User::factory()->create([
        'password' => 'password123',
    ]);

    postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(401)
        ->assertJson([
            'message' => __('auth.invalid_credentials'),
            'errors' => [__('auth.invalid_credentials')],
        ]);

    postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ], ['Accept-Language' => 'ar'])
        ->assertStatus(401)
        ->assertJson([
            'message' => __('auth.invalid_credentials', [], 'ar'),
            'errors' => [__('auth.invalid_credentials', [], 'ar')],
        ]);
});

it('returns authenticated user wrapped in data envelope', function (): void {
    $user = User::factory()->create([
        'role' => UserRole::USER->value,
    ]);

    actingAs($user, 'api')
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.role', UserRole::USER->value)
        ->assertJsonMissingPath('user');
});

it('logs out and invalidates the current jwt token', function (): void {
    $user = User::factory()->create();
    $token = JWTAuth::fromUser($user);

    withToken($token)
        ->postJson('/api/auth/logout')
        ->assertOk()
        ->assertJson([
            'message' => __('auth.successfully_logged_out'),
        ]);

    withToken($token)
        ->getJson('/api/auth/me')
        ->assertUnauthorized();
});

it('normalizes email inputs on api login and returns 422 on non-string email payloads', function (): void {
    $user = User::factory()->create([
        'email' => 'Member@Example.com',
        'password' => 'password123',
    ]);

    expect($user->fresh()->email)->toBe('member@example.com');

    postJson('/api/auth/login', [
        'email' => '  MEMBER@Example.COM  ',
        'password' => 'password123',
    ])->assertOk()
        ->assertJsonPath('user.email', 'member@example.com');

    postJson('/api/auth/login', [
        'email' => ['not-a-string'],
        'password' => 'password123',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});
