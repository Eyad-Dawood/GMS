<?php

use App\Enums\Auth\UserRole;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\Concerns\BelongsToGym;
use App\Models\Gym;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

uses(RefreshDatabase::class);

#[Fillable(['gym_id', 'category_id', 'title'])]
class P1ProbeItem extends Model
{
    use BelongsToGym;

    protected $table = 'p1_probe_items';
}

#[Fillable(['gym_id', 'name'])]
class P1ProbeCategory extends Model
{
    use BelongsToGym;

    protected $table = 'p1_probe_categories';
}

class P1ProbeTenantJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $gymId) {}

    public function handle(TenantContext $context): void
    {
        $context->set($this->gymId);
    }
}

it('allows returning owner login to own gym and denies foreign-gym, missing-context, and cross-role portal access', function (): void {
    $billingA = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create();
    $billingB = BillingAccount::factory()->tier(SubscriptionTier::ENTERPRISE)->create();
    $gymA = Gym::factory()->for($billingA)->create(['name' => 'Alpha Gym', 'timezone' => 'UTC']);
    $gymB = Gym::factory()->for($billingB)->create(['name' => 'Beta Gym', 'timezone' => 'Europe/London']);

    $ownerA = User::factory()->owner($gymA)->create(['password' => 'password123']);
    User::factory()->owner($gymB)->create();
    $orphanOwner = User::factory()->create(['role' => UserRole::OWNER->value, 'gym_id' => null]);
    $superAdmin = User::factory()->superAdmin()->create();

    get(route('platform.gyms.index'))->assertRedirect(route('login'));
    get(route('owner.dashboard'))->assertRedirect(route('login'));
    get(route('owner.gyms.show', $gymA))->assertRedirect(route('login'));

    session()->forget('url.intended');

    post(route('login.attempt'), [
        'email' => $ownerA->email,
        'password' => 'password123',
    ])->assertRedirect(route('owner.dashboard'));

    get(route('owner.dashboard'))->assertRedirect(route('owner.gyms.show', $gymA));
    get(route('owner.gyms.show', $gymA))
        ->assertOk()
        ->assertSee('Alpha Gym')
        ->assertSee(SubscriptionTier::STARTER->label());

    get(route('owner.gyms.show', $gymB))->assertForbidden();
    get(route('platform.gyms.index'))->assertForbidden();

    actingAs($orphanOwner, 'web')->get(route('owner.dashboard'))->assertForbidden();
    actingAs($orphanOwner, 'web')->get(route('owner.gyms.show', $gymA))->assertForbidden();

    actingAs($superAdmin, 'web')
        ->get(route('platform.gyms.index'))
        ->assertOk()
        ->assertSee('Alpha Gym')
        ->assertSee('Beta Gym');

    actingAs($superAdmin, 'web')
        ->get(route('platform.gyms.index', ['q' => 'Beta']))
        ->assertOk()
        ->assertSee('Beta Gym')
        ->assertDontSee('Alpha Gym');

    actingAs($superAdmin, 'web')->get(route('owner.dashboard'))->assertForbidden();
    actingAs($superAdmin, 'web')->get(route('owner.gyms.show', $gymA))->assertForbidden();
});

it('enforces BelongsToGym global scope, write ownership, related record ownership, and missing context fail-closed', function (): void {
    Schema::create('p1_probe_categories', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
        $table->string('name');
        $table->timestamps();
    });

    Schema::create('p1_probe_items', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
        $table->foreignId('category_id')->nullable()->constrained('p1_probe_categories')->nullOnDelete();
        $table->string('title');
        $table->timestamps();
    });

    try {
        $gymA = Gym::factory()->create();
        $gymB = Gym::factory()->create();
        $context = app(TenantContext::class);

        $context->clear();
        expect(P1ProbeItem::query()->count())->toBe(0);
        expect(fn () => P1ProbeItem::query()->create(['title' => 'No Context']))
            ->toThrow(AuthorizationException::class);

        $categoryA = $context->runFor($gymA->id, fn () => P1ProbeCategory::query()->create(['name' => 'Cardio A']));
        $itemA = $context->runFor($gymA->id, fn () => P1ProbeItem::query()->create([
            'category_id' => $categoryA->id,
            'title' => 'Treadmill A',
        ]));
        $categoryB = $context->runFor($gymB->id, fn () => P1ProbeCategory::query()->create(['name' => 'Weights B']));
        $itemB = $context->runFor($gymB->id, fn () => P1ProbeItem::query()->create([
            'category_id' => $categoryB->id,
            'title' => 'Squat Rack B',
        ]));

        $context->runFor($gymA->id, function () use ($gymB, $itemA, $itemB, $categoryA, $categoryB): void {
            expect(P1ProbeItem::query()->pluck('id')->all())->toBe([$itemA->id])
                ->and(P1ProbeItem::query()->find($itemB->id))->toBeNull();

            // Cross-tenant gym_id on create
            expect(fn () => P1ProbeItem::query()->create([
                'gym_id' => $gymB->id,
                'title' => 'Spoofed',
            ]))->toThrow(AuthorizationException::class);

            // Cross-tenant update/delete on unscoped foreign record
            $foreign = P1ProbeItem::withoutGymScope()->findOrFail($itemB->id);
            expect(fn () => $foreign->update(['title' => 'Hijacked']))
                ->toThrow(AuthorizationException::class);
            expect(fn () => $foreign->delete())
                ->toThrow(AuthorizationException::class);

            // Attempt to mutate own record's gym_id
            expect(fn () => $itemA->update(['gym_id' => $gymB->id]))
                ->toThrow(AuthorizationException::class);

            // Scoped related ID validation & assertion
            P1ProbeItem::assertOwnedByCurrentGym($categoryA);
            expect(fn () => P1ProbeItem::assertOwnedByCurrentGym($categoryB))
                ->toThrow(AuthorizationException::class);

            $crossTenantValidation = Validator::make(
                ['category_id' => $categoryB->id],
                ['category_id' => ['required', P1ProbeItem::existsInCurrentGymRule('p1_probe_categories')]]
            );
            expect($crossTenantValidation->fails())->toBeTrue();

            $ownTenantValidation = Validator::make(
                ['category_id' => $categoryA->id],
                ['category_id' => ['required', P1ProbeItem::existsInCurrentGymRule('p1_probe_categories')]]
            );
            expect($ownTenantValidation->passes())->toBeTrue();
        });

        expect(P1ProbeItem::query()->count())->toBe(0);
    } finally {
        Schema::dropIfExists('p1_probe_items');
        Schema::dropIfExists('p1_probe_categories');
    }
});

it('clears tenant context after queued jobs complete so workers never leak across gyms', function (): void {
    $gym = Gym::factory()->create();
    $context = app(TenantContext::class);

    $context->set($gym->id);
    dispatch_sync(new P1ProbeTenantJob($gym->id));

    expect($context->id())->toBeNull()
        ->and($context->hasTenant())->toBeFalse();
});

it('supports reversible P1 migrations on populated data and preserves starter JWT auth contracts', function (): void {
    $gym = Gym::factory()->create();
    $user = User::factory()->owner($gym)->create(['password' => 'password123']);

    $loginResponse = postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
    ])->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user']);

    $token = $loginResponse->json('access_token');

    withToken($token)
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.role', UserRole::OWNER->value);

    $refreshed = withToken($token)
        ->postJson('/api/auth/refresh')
        ->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user']);

    withToken($refreshed->json('access_token'))
        ->postJson('/api/auth/logout')
        ->assertOk();

    // Rollback through P1 migrations on populated database and re-migrate cleanly
    $stepsToRollbackP1 = DB::table('migrations')
        ->where('migration', '>=', '2026_12_02_140151_create_billing_accounts_table')
        ->count();
    Artisan::call('migrate:rollback', ['--step' => $stepsToRollbackP1, '--force' => true]);

    expect(Schema::hasColumn('users', 'gym_id'))->toBeFalse()
        ->and(Schema::hasTable('owner_invitations'))->toBeFalse()
        ->and(Schema::hasTable('gyms'))->toBeFalse()
        ->and(Schema::hasTable('billing_accounts'))->toBeFalse()
        ->and(User::query()->whereKey($user->id)->exists())->toBeTrue();

    Artisan::call('migrate', ['--force' => true]);

    expect(Schema::hasColumn('users', 'gym_id'))->toBeTrue()
        ->and(Schema::hasTable('owner_invitations'))->toBeTrue()
        ->and(Schema::hasTable('gyms'))->toBeTrue()
        ->and(Schema::hasTable('billing_accounts'))->toBeTrue();
});

it('renders missing tenant context as json 403 for api requests and html 403 for web requests via centralized handler', function (): void {
    Route::middleware(['api', 'auth:api', 'tenant'])
        ->get('/api/_test-tenant-missing', fn () => response()->json(['ok' => true]));

    $orphanOwner = User::factory()->create(['role' => UserRole::OWNER->value, 'gym_id' => null]);

    $webForbidden = actingAs($orphanOwner, 'web')->get(route('owner.dashboard'));
    $webForbidden->assertForbidden();
    expect($webForbidden->headers->get('Content-Type'))->not->toContain('application/json');

    actingAs($orphanOwner, 'api')
        ->getJson('/api/_test-tenant-missing')
        ->assertForbidden()
        ->assertJson([
            'message' => __('tenancy.missing_context'),
            'errors' => [],
        ]);
});
