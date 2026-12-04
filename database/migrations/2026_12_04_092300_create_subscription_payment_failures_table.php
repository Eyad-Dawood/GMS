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
        Schema::create('subscription_payment_failures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_period_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->string('external_reference', 191)->nullable();
            $table->unsignedBigInteger('attempted_amount_piasters')->nullable();
            $table->string('currency', 3);
            $table->timestamp('failed_at');
            $table->text('reason');
            $table->boolean('ignored_as_stale')->default(false);
            $table->foreignId('recorded_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['billing_account_id', 'failed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_payment_failures');
    }
};
