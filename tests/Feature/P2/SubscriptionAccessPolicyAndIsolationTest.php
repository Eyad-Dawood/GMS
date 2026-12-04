<?php

use App\DTOs\Billing\SubscriptionSnapshot;
use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionOperation;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\User;
use App\Services\Billing\SubscriptionAccessPolicy;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withToken;

uses(RefreshDatabase::class);

class P2ProbeOperationalJob implements ShouldQueue
{
    use Queueable;

    public static bool $executed = false;

    public function __construct(public int $gymId) {}

    public function handle(TenantContext $tenantContext, SubscriptionAccessPolicy $policy): void
    {
        $tenantContext->runFor($this->gymId, function () use ($policy): void {
            $policy->assertCurrentTenantAllows(SubscriptionOperation::NEW_OPERATIONAL_WORK);
            self::$executed = true;
        });
    }
}

it('enforces subscription access policy across Enterprise siblings, independent gym, web/JWT/job entry points, and owner privacy boundaries', function (): void {
    Route::middleware(['api', 'auth:api', 'tenant', 'subscription:new_operational_work'])
        ->post('/api/_test-p2-operational', fn () => response()->json(['ok' => true]));

    Route::middleware(['api', 'auth:api', 'tenant', 'subscription:checkout_open_visit'])
        ->post('/api/_test-p2-checkout', fn () => response()->json(['ok' => true]));

    Route::middleware(['api', 'auth:api', 'tenant', 'subscription:offline_scan_reconciliation'])
        ->post('/api/_test-p2-offline-replay', fn () => response()->json(['ok' => true]));

    Route::middleware(['api', 'auth:api', 'tenant', 'subscription:existing_financial_settlement'])
        ->post('/api/_test-p2-existing-settlement', fn () => response()->json(['ok' => true]));

    $start = CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC');
    travelTo($start);

    $superAdmin = User::factory()->superAdmin()->create();
    $enterpriseAccount = BillingAccount::factory()->enterprisePrice(250000)->create();
    $gymA = Gym::factory()->for($enterpriseAccount)->create(['name' => 'Enterprise Cairo', 'timezone' => 'Africa/Cairo']);
    $gymB = Gym::factory()->for($enterpriseAccount)->create(['name' => 'Enterprise NYC', 'timezone' => 'America/New_York']);
    $ownerA = User::factory()->owner($gymA)->create(['password' => 'password123']);
    $ownerB = User::factory()->owner($gymB)->create(['password' => 'password123']);
    $enterpriseAccount->update(['billing_contact_user_id' => $ownerA->id]);

    $independentAccount = BillingAccount::factory()->tier(SubscriptionTier::STARTER)->create();
    $gymC = Gym::factory()->for($independentAccount)->create(['name' => 'Independent Gym', 'timezone' => 'UTC']);
    $ownerC = User::factory()->owner($gymC)->create(['password' => 'password123']);
    $independentAccount->update(['billing_contact_user_id' => $ownerC->id]);

    // Pay first Enterprise period starting Jan 15 (2027-01-15 -> 2027-02-15)
    travelTo(CarbonImmutable::parse('2027-01-05 10:00:00', 'UTC'));
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $enterpriseAccount), [
            'amount_egp' => '2500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'ENT-CONFIDENTIAL-REF-01',
            'paid_at' => '2027-01-05 10:00:00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $policy = app(SubscriptionAccessPolicy::class);

    // During TRIALING: both siblings permit operational work, owners cannot view/mutate platform billing or sibling workspaces
    $tokenA = postJson('/api/auth/login', ['email' => $ownerA->email, 'password' => 'password123'])->json('access_token');
    $tokenB = postJson('/api/auth/login', ['email' => $ownerB->email, 'password' => 'password123'])->json('access_token');

    withToken($tokenA)->postJson('/api/_test-p2-operational')->assertOk();
    withToken($tokenB)->postJson('/api/_test-p2-operational')->assertOk();

    // Owner A sees own dashboard with Cairo local deadline, WITHOUT detailed payment reference or sibling gym B
    actingAs($ownerA, 'web')
        ->get(route('owner.gyms.show', $gymA))
        ->assertOk()
        ->assertSee($gymA->trialEndsAtLocal()->format('Y-m-d H:i:s T'))
        ->assertDontSee('ENT-CONFIDENTIAL-REF-01')
        ->assertDontSee('Enterprise NYC');

    // Owner B sees NYC local deadline and cannot open sibling gym A or platform billing routes
    actingAs($ownerB, 'web')
        ->get(route('owner.gyms.show', $gymB))
        ->assertOk()
        ->assertSee($gymB->trialEndsAtLocal()->format('Y-m-d H:i:s T'))
        ->assertDontSee('ENT-CONFIDENTIAL-REF-01');

    actingAs($ownerB, 'web')->get(route('owner.gyms.show', $gymA))->assertForbidden();
    actingAs($ownerA, 'web')->get(route('platform.billing-accounts.show', $enterpriseAccount))->assertForbidden();

    actingAs($superAdmin, 'web')
        ->get(route('platform.billing-accounts.show', $enterpriseAccount))
        ->assertOk()
        ->assertSee('ENT-CONFIDENTIAL-REF-01')
        ->assertViewHas('billingAccount', fn (BillingAccount $account): bool => $account->relationLoaded('gyms') && $account->relationLoaded('subscriptionPayments'))
        ->assertViewHas('snapshot', fn (mixed $snapshot): bool => $snapshot instanceof SubscriptionSnapshot)
        ->assertViewHas('tierEvaluations', fn (array $evaluations): bool => count($evaluations) === count(SubscriptionTier::cases()))
        ->assertViewHas('tiers', SubscriptionTier::cases());
    actingAs($ownerA, 'web')->get(route('platform.billing-settings.edit'))->assertForbidden();
    actingAs($ownerA, 'web')->post(route('platform.billing-accounts.payments.store', $enterpriseAccount), [])->assertForbidden();
    actingAs($ownerA, 'web')->post(route('platform.billing-accounts.trial-tier', $enterpriseAccount), ['tier' => 'starter'])->assertForbidden();
    actingAs($ownerA, 'web')->delete(route('platform.billing-accounts.cancel-schedule-tier', $enterpriseAccount))->assertForbidden();

    // During GRACE (Feb 16, 2027, WITHOUT running scheduler first -> live evaluation!)
    travelTo(CarbonImmutable::parse('2027-02-16 10:00:00', 'UTC'));
    expect($policy->evaluate($gymA)->status)->toBe(SubscriptionStatus::GRACE);
    withToken($tokenA)->postJson('/api/_test-p2-operational')->assertOk();
    withToken($tokenB)->postJson('/api/_test-p2-operational')->assertOk();

    actingAs($ownerA, 'web')
        ->get(route('owner.gyms.show', $gymA))
        ->assertOk()
        ->assertSee(__('billing.owner_grace_banner_title'));

    // During RESTRICTED (Feb 19, 2027 — past 72h grace, WITHOUT scheduler catch-up)
    travelTo(CarbonImmutable::parse('2027-02-19 10:00:00', 'UTC'));
    expect($policy->evaluate($gymA)->status)->toBe(SubscriptionStatus::RESTRICTED)
        ->and($policy->allows($gymA, SubscriptionOperation::AUTHENTICATION_AND_RECOVERY))->toBeTrue()
        ->and($policy->allows($gymA, SubscriptionOperation::OWNER_BILLING_STATUS))->toBeTrue()
        ->and($policy->allows($gymA, SubscriptionOperation::SUPER_ADMIN_BILLING_RECOVERY))->toBeTrue()
        ->and($policy->allows($gymA, SubscriptionOperation::SECURITY_AND_BILLING_COMMUNICATION))->toBeTrue()
        ->and($policy->allows($gymA, SubscriptionOperation::OPERATIONAL_COMMUNICATION))->toBeFalse();

    // Auth / owner status / checkout / offline replay / existing settlement remain permitted; new operational work is denied
    withToken($tokenA)->getJson('/api/auth/me')->assertOk();
    withToken($tokenA)->postJson('/api/_test-p2-checkout')->assertOk();
    withToken($tokenA)->postJson('/api/_test-p2-offline-replay')->assertOk();
    withToken($tokenA)->postJson('/api/_test-p2-existing-settlement')->assertOk();
    withToken($tokenA)->postJson('/api/_test-p2-operational')->assertForbidden()->assertJsonPath('message', __('billing.subscription_restricted'));
    withToken($tokenB)->postJson('/api/_test-p2-operational')->assertForbidden();

    // Queued job checking operational access fails and cleans TenantContext on failure
    $tenantContext = app(TenantContext::class);
    expect(fn () => dispatch_sync(new P2ProbeOperationalJob($gymA->id)))->toThrow(BusinessException::class);
    expect($tenantContext->id())->toBeNull();

    // Owner dashboard remains accessible in RESTRICTED with clear resolution instructions
    actingAs($ownerA, 'web')
        ->get(route('owner.gyms.show', $gymA))
        ->assertOk()
        ->assertSee(__('billing.owner_restricted_banner_title'))
        ->assertSee(__('billing.owner_instructions.restricted'));

    // Settle Enterprise account -> restores both siblings A & B without affecting independent Gym C (still restricted from unpaid trial)
    actingAs($superAdmin, 'web')
        ->post(route('platform.billing-accounts.payments.store', $enterpriseAccount), [
            'amount_egp' => '2500.00',
            'currency' => BillingCurrency::EGP->value,
            'external_reference' => 'ENT-RESTORE-02',
            'paid_at' => '2027-02-19 10:00:00',
        ])
        ->assertRedirect();

    withToken($tokenA)->postJson('/api/_test-p2-operational')->assertOk();
    withToken($tokenB)->postJson('/api/_test-p2-operational')->assertOk();

    P2ProbeOperationalJob::$executed = false;
    dispatch_sync(new P2ProbeOperationalJob($gymA->id));
    expect(P2ProbeOperationalJob::$executed)->toBeTrue()
        ->and($tenantContext->id())->toBeNull();

    expect($policy->evaluate($gymC)->status)->toBe(SubscriptionStatus::RESTRICTED);
});
