<?php

use App\Enums\Auth\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

test('guest can view the web login page', function () {
    get(route('login'))
        ->assertOk()
        ->assertSee('Sign in');
});

test('user can log in via web session and is redirected to pulse by default', function () {
    $user = User::factory()->create([
        'role' => UserRole::ADMIN->value,
        'password' => 'password123',
    ]);

    $response = post(route('login.attempt'), [
        'email' => $user->email,
        'password' => 'password123',
    ]);

    $response->assertRedirect('/'.ltrim((string) config('pulse.path', 'pulse'), '/'));
    assertAuthenticatedAs($user, 'web');
});

test('web login fails with invalid credentials', function () {
    $user = User::factory()->create([
        'password' => 'password123',
    ]);

    $response = post(route('login.attempt'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors('email');
    assertGuest('web');
});

test('authenticated web user can log out', function () {
    $user = User::factory()->create();

    actingAs($user, 'web')
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    assertGuest('web');
});

test('role middleware works for web session users and returns 403 html on forbidden', function () {
    Route::middleware(['web', 'auth:web', 'role:'.UserRole::ADMIN->value])
        ->get('/_test-web-admin', fn () => 'admin-ok');

    $admin = User::factory()->admin()->create();
    $nonAdmin = User::factory()->create(['role' => UserRole::USER->value]);

    actingAs($admin, 'web')
        ->get('/_test-web-admin')
        ->assertOk()
        ->assertSee('admin-ok');

    $forbidden = actingAs($nonAdmin, 'web')->get('/_test-web-admin');
    $forbidden->assertForbidden();
    expect($forbidden->headers->get('Content-Type'))->not->toContain('application/json');
});

test('role middleware still returns json 403 for api requests', function () {
    Route::middleware(['api', 'auth:api', 'role:'.UserRole::ADMIN->value])
        ->get('/api/_test-api-admin', fn () => response()->json(['ok' => true]));

    $nonAdmin = User::factory()->create(['role' => UserRole::USER->value]);

    actingAs($nonAdmin, 'api')
        ->getJson('/api/_test-api-admin')
        ->assertForbidden()
        ->assertJson([
            'message' => __('auth.unauthorized_access'),
            'errors' => [__('auth.unauthorized_access')],
        ]);
});
