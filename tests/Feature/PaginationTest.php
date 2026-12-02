<?php

use App\Http\Controllers\Api\Concerns\RespondsWithApi;
use App\Http\Resources\UserResource;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\OtpCode;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Validation\GeneralRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

it('applies the global default page size to all application models', function (): void {
    $expectedDefault = (int) config('pagination.default', 15);

    expect($expectedDefault)->toBe(15);

    foreach ([User::class, OtpCode::class, BillingAccount::class, Gym::class, OwnerInvitation::class] as $modelClass) {
        expect((new $modelClass)->getPerPage())->toBe($expectedDefault);
    }

    Gym::factory()->count(18)->create();

    expect(Gym::query()->paginate()->perPage())->toBe(15)
        ->and(Gym::query()->simplePaginate()->perPage())->toBe(15)
        ->and(Gym::query()->cursorPaginate()->perPage())->toBe(15);
});

it('reflects global default changes on models without overrides and prioritizes model overrides', function (): void {
    config()->set('pagination.default', 7);
    config()->set('pagination.models', [
        Gym::class => 4,
    ]);

    Gym::factory()->count(9)->create();
    User::factory()->count(9)->create();

    expect((new User)->getPerPage())->toBe(7)
        ->and((new Gym)->getPerPage())->toBe(4)
        ->and(User::query()->paginate()->perPage())->toBe(7)
        ->and(Gym::query()->paginate()->perPage())->toBe(4)
        ->and(Gym::query()->paginate()->items())->toHaveCount(4);
});

it('preserves explicit paginate arguments and native setPerPage precedence', function (): void {
    config()->set('pagination.default', 10);
    config()->set('pagination.models', [
        User::class => 6,
    ]);

    User::factory()->count(12)->create();

    $model = new User;
    $model->setPerPage(3);

    expect($model->getPerPage())->toBe(3)
        ->and($model->newQuery()->paginate()->perPage())->toBe(3)
        ->and(User::query()->paginate(2)->perPage())->toBe(2)
        ->and(User::query()->simplePaginate(5)->perPage())->toBe(5)
        ->and(User::query()->cursorPaginate(4)->perPage())->toBe(4);
});

it('validates client-controlled per_page against config max and falls back to model default', function (): void {
    config()->set('pagination.default', 6);
    config()->set('pagination.max', 12);

    Route::middleware('api')->get('/api/_test-paginated-users', function (Request $request) {
        $validated = $request->validate([
            'per_page' => ['sometimes', ...GeneralRules::perPage()],
        ]);

        $perPage = $validated['per_page'] ?? null;
        $paginator = User::query()->paginate($perPage);

        $responder = new class
        {
            use RespondsWithApi;

            public function send($collection)
            {
                return $this->respondPaginated($collection);
            }
        };

        return $responder->send(UserResource::collection($paginator));
    });

    User::factory()->count(15)->create();

    getJson('/api/_test-paginated-users')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 6)
        ->assertJsonCount(6, 'data');

    getJson('/api/_test-paginated-users?per_page=10')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonCount(10, 'data');

    getJson('/api/_test-paginated-users?per_page=13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');

    getJson('/api/_test-paginated-users?per_page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

it('uses centralized pagination defaults on platform web directories and preserves query strings', function (): void {
    config()->set('pagination.default', 2);

    $superAdmin = User::factory()->superAdmin()->create();
    Gym::factory()->count(3)->create(['name' => 'SearchMatch Gym']);
    OwnerInvitation::factory()->count(3)->create(['invited_by_user_id' => $superAdmin->id]);

    $gymsResponse = actingAs($superAdmin, 'web')
        ->get(route('platform.gyms.index', ['q' => 'SearchMatch']))
        ->assertOk();

    $gymsPaginator = $gymsResponse->viewData('gyms');
    expect($gymsPaginator->perPage())->toBe(2)
        ->and($gymsPaginator->total())->toBe(3)
        ->and($gymsPaginator->nextPageUrl())->toContain('q=SearchMatch');

    $invitationsResponse = actingAs($superAdmin, 'web')
        ->get(route('platform.invitations.index'))
        ->assertOk();

    $invitationsPaginator = $invitationsResponse->viewData('invitations');
    expect($invitationsPaginator->perPage())->toBe(2)
        ->and($invitationsPaginator->total())->toBe(3);
});
