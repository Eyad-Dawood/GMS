<?php

use App\Enums\Auth\UserRole;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

test('super admin can log in via web session and is redirected to platform gyms', function () {
    $user = User::factory()->superAdmin()->create([
        'password' => 'password123',
    ]);

    $response = post(route('login.attempt'), [
        'email' => $user->email,
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('platform.gyms.index'));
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
    Route::middleware(['web', 'auth:web', 'role:'.UserRole::SUPER_ADMIN->value])
        ->get('/_test-web-super-admin', fn () => 'super-admin-ok');

    $superAdmin = User::factory()->superAdmin()->create();
    $nonAdmin = User::factory()->create(['role' => UserRole::USER->value]);

    actingAs($superAdmin, 'web')
        ->get('/_test-web-super-admin')
        ->assertOk()
        ->assertSee('super-admin-ok');

    $forbidden = actingAs($nonAdmin, 'web')->get('/_test-web-super-admin');
    $forbidden->assertForbidden();
    expect($forbidden->headers->get('Content-Type'))->not->toContain('application/json');
});

test('role middleware still returns json 403 for api requests', function () {
    Route::middleware(['api', 'auth:api', 'role:'.UserRole::SUPER_ADMIN->value])
        ->get('/api/_test-api-super-admin', fn () => response()->json(['ok' => true]));

    $nonAdmin = User::factory()->create(['role' => UserRole::USER->value]);

    actingAs($nonAdmin, 'api')
        ->getJson('/api/_test-api-super-admin')
        ->assertForbidden()
        ->assertJson([
            'message' => __('auth.unauthorized_access'),
            'errors' => [],
        ]);
});

test('BusinessException extends HttpException, supports named args and headers, and is rendered centrally for web and api', function () {
    $defaultException = new BusinessException(message: 'Bad input');
    expect($defaultException)->toBeInstanceOf(HttpException::class)
        ->and($defaultException->getStatus())->toBe(HttpStatus::BAD_REQUEST)
        ->and($defaultException->getStatusCode())->toBe(400)
        ->and(app(ExceptionHandler::class)->shouldReport($defaultException))->toBeFalse();

    $customException = new BusinessException(
        message: 'Custom error',
        statusCode: HttpStatus::CONFLICT,
        headers: ['X-Business-Header' => 'preserved'],
    );

    Route::middleware('web')->get('/_test-web-business-exception', fn () => throw $customException);
    Route::middleware('api')->get('/api/_test-api-business-exception', fn () => throw $customException);

    $webResponse = get('/_test-web-business-exception');
    $webResponse->assertStatus(409)
        ->assertHeader('X-Business-Header', 'preserved');
    expect($webResponse->headers->get('Content-Type'))->not->toContain('application/json');

    $apiResponse = $this->getJson('/api/_test-api-business-exception');
    $apiResponse->assertStatus(409)
        ->assertHeader('X-Business-Header', 'preserved')
        ->assertJson([
            'message' => 'Custom error',
            'errors' => [],
        ]);
    expect($apiResponse->getContent())->toContain('"errors":{}');
});
