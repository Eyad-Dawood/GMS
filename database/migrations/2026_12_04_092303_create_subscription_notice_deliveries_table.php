<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscription_notice_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_period_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('notice_type');
            $table->string('deduplication_key', 191)->unique();
            $table->timestamp('effective_at');
            $table->timestamp('queued_at');
            $table->timestamps();

            $table->index(
                ['billing_account_id', 'notice_type'],
                'snd_billing_account_notice_type_index'
            ); #explicitly name the index for clarity and to avoid long index name exception
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_notice_deliveries');
    }
};
