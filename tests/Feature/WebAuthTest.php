<?php

use App\Enums\Auth\UserRole;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\from;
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

test('owner can log in via web session and is redirected to owner dashboard', function () {
    $owner = User::factory()->owner()->create([
        'password' => 'password123',
    ]);

    $response = post(route('login.attempt'), [
        'email' => $owner->email,
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('owner.dashboard'));
    assertAuthenticatedAs($owner, 'web');
});

test('web login preserves intended url redirect for supported portal roles', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'password' => 'password123',
    ]);
    $gym = Gym::factory()->create();
    $owner = User::factory()->owner($gym)->create([
        'password' => 'password123',
    ]);

    get(route('platform.invitations.index'))->assertRedirect(route('login'));

    post(route('login.attempt'), [
        'email' => $superAdmin->email,
        'password' => 'password123',
    ])->assertRedirect(route('platform.invitations.index'));

    actingAs($superAdmin, 'web')->post(route('logout'))->assertRedirect(route('login'));

    get(route('owner.gyms.show', $gym))->assertRedirect(route('login'));

    post(route('login.attempt'), [
        'email' => $owner->email,
        'password' => 'password123',
    ])->assertRedirect(route('owner.gyms.show', $gym));
});

test('web login prevents unsupported roles from establishing a session and never redirects to pulse', function () {
    $unsupportedUser = User::factory()->create([
        'role' => UserRole::USER->value,
        'password' => 'password123',
    ]);

    $response = from(route('login'))->post(route('login.attempt'), [
        'email' => $unsupportedUser->email,
        'password' => 'password123',
        'remember' => '1',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.unauthorized_access')])
        ->assertCookieMissing(Auth::guard('web')->getRecallerName());
    expect($response->headers->get('Location'))->not->toContain('/'.ltrim((string) config('pulse.path', 'pulse'), '/'));
    assertGuest('web');

    from(route('login'))->post(route('login.attempt'), [
        'email' => $unsupportedUser->email,
        'password' => 'wrong-password',
    ])->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
    assertGuest('web');
});

test('already authenticated web users visiting login are redirected to their portal or rejected if unsupported', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $owner = User::factory()->owner()->create();
    $unsupportedUser = User::factory()->create(['role' => UserRole::USER->value]);

    actingAs($superAdmin, 'web')
        ->get(route('login'))
        ->assertRedirect(route('platform.gyms.index'));

    actingAs($owner, 'web')
        ->get(route('login'))
        ->assertRedirect(route('owner.dashboard'));

    actingAs($unsupportedUser, 'web')
        ->get(route('login'))
        ->assertForbidden();
});

test('web login fails with invalid credentials', function () {
    $user = User::factory()->superAdmin()->create([
        'password' => 'password123',
    ]);

    $response = from(route('login'))->post(route('login.attempt'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
    assertGuest('web');
});

test('authenticated web user can log out', function () {
    $user = User::factory()->superAdmin()->create();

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
