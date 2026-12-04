<?php

use App\Enums\Auth\UserRole;
use App\Enums\Billing\SubscriptionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('billing_accounts', function (Blueprint $table): void {
            $table->foreignId('billing_contact_user_id')
                ->nullable()
                ->after('name')
                ->constrained('users')
                ->nullOnDelete();
            $table->string('subscription_status')
                ->default(SubscriptionStatus::TRIALING->value)
                ->after('subscription_tier');
            $table->unsignedBigInteger('negotiated_enterprise_price_piasters')
                ->nullable()
                ->after('subscription_status');
            $table->unsignedTinyInteger('billing_anchor_day')
                ->nullable()
                ->after('trial_ends_at');
            $table->string('billing_anchor_time', 8)
                ->nullable()
                ->after('billing_anchor_day');
            $table->string('scheduled_tier')
                ->nullable()
                ->after('billing_anchor_time');
            $table->foreignId('scheduled_tier_requested_by_user_id')
                ->nullable()
                ->after('scheduled_tier')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('scheduled_tier_requested_at')
                ->nullable()
                ->after('scheduled_tier_requested_by_user_id');
        });

        DB::table('billing_accounts')
            ->whereNull('billing_contact_user_id')
            ->orderBy('id')
            ->chunkById(100, function ($accounts): void {
                foreach ($accounts as $account) {
                    $ownerId = DB::table('users')
                        ->join('gyms', 'gyms.id', '=', 'users.gym_id')
                        ->where('gyms.billing_account_id', $account->id)
                        ->where('users.role', UserRole::OWNER->value)
                        ->orderBy('gyms.id')
                        ->orderBy('users.id')
                        ->value('users.id');

                    if ($ownerId !== null) {
                        DB::table('billing_accounts')
                            ->where('id', $account->id)
                            ->update(['billing_contact_user_id' => $ownerId]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            Schema::table('billing_accounts', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('billing_contact_user_id');
                $table->dropConstrainedForeignId('scheduled_tier_requested_by_user_id');
                $table->dropColumn([
                    'subscription_status',
                    'negotiated_enterprise_price_piasters',
                    'billing_anchor_day',
                    'billing_anchor_time',
                    'scheduled_tier',
                    'scheduled_tier_requested_at',
                ]);
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};
