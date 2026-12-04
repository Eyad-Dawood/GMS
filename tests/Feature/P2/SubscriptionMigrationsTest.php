<?php

use App\Enums\Auth\UserRole;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(DatabaseMigrations::class);

it('supports reversible Phase 2 migrations and backfills billing_contact_user_id from populated P1 data', function (): void {
    $stepsToRollbackP2 = DB::table('migrations')
        ->where('migration', '>', '2026_12_02_140154_add_gym_id_to_users_table')
        ->count();

    // 1. Roll back Phase 2 schema to P1 state, populate P1 gyms & multiple owners, and migrate forward to verify earliest owner backfill
    Artisan::call('migrate:rollback', ['--step' => $stepsToRollbackP2, '--force' => true]);

    expect(Schema::hasTable('subscription_periods'))->toBeFalse()
        ->and(Schema::hasTable('subscription_payments'))->toBeFalse()
        ->and(Schema::hasColumn('billing_accounts', 'billing_contact_user_id'))->toBeFalse();

    $billingId = DB::table('billing_accounts')->insertGetId([
        'name' => 'Populated P1 Enterprise',
        'subscription_tier' => SubscriptionTier::ENTERPRISE->value,
        'trial_starts_at' => '2027-01-01 10:00:00',
        'trial_ends_at' => '2027-01-15 10:00:00',
        'created_at' => '2027-01-01 10:00:00',
        'updated_at' => '2027-01-01 10:00:00',
    ]);

    $firstGymId = DB::table('gyms')->insertGetId([
        'billing_account_id' => $billingId,
        'name' => 'Populated P1 Gym 1',
        'slug' => 'populated-p1-gym-1',
        'timezone' => 'Africa/Cairo',
        'created_at' => '2027-01-01 10:00:00',
        'updated_at' => '2027-01-01 10:00:00',
    ]);

    $secondGymId = DB::table('gyms')->insertGetId([
        'billing_account_id' => $billingId,
        'name' => 'Populated P1 Gym 2',
        'slug' => 'populated-p1-gym-2',
        'timezone' => 'UTC',
        'created_at' => '2027-01-01 10:00:00',
        'updated_at' => '2027-01-01 10:00:00',
    ]);

    $firstOwner = User::factory()->create([
        'role' => UserRole::OWNER->value,
        'gym_id' => $firstGymId,
    ]);

    User::factory()->create([
        'role' => UserRole::OWNER->value,
        'gym_id' => $secondGymId,
    ]);

    Artisan::call('migrate', ['--force' => true]);

    expect(Schema::hasTable('subscription_periods'))->toBeTrue()
        ->and(Schema::hasTable('subscription_payments'))->toBeTrue()
        ->and(Schema::hasColumn('billing_accounts', 'billing_contact_user_id'))->toBeTrue()
        ->and((int) BillingAccount::query()->findOrFail($billingId)->billing_contact_user_id)->toBe($firstOwner->id);

    // 2. Verify reversible rollback and re-migrate on populated Phase 2 data preserve P1 tables and rows
    Artisan::call('migrate:rollback', ['--step' => $stepsToRollbackP2, '--force' => true]);

    expect(Schema::hasTable('subscription_periods'))->toBeFalse()
        ->and(Schema::hasColumn('billing_accounts', 'billing_contact_user_id'))->toBeFalse()
        ->and(BillingAccount::query()->whereKey($billingId)->exists())->toBeTrue()
        ->and(DB::table('gyms')->where('billing_account_id', $billingId)->count())->toBe(2)
        ->and(User::query()->whereKey($firstOwner->id)->value('gym_id'))->toBe($firstGymId);

    Artisan::call('migrate', ['--force' => true]);

    expect(Schema::hasTable('subscription_periods'))->toBeTrue()
        ->and(Schema::hasColumn('billing_accounts', 'billing_contact_user_id'))->toBeTrue()
        ->and((int) BillingAccount::query()->findOrFail($billingId)->billing_contact_user_id)->toBe($firstOwner->id);
});
