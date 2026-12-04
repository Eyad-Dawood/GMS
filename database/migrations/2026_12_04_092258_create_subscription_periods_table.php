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
        Schema::create('subscription_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_account_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence_number');
            $table->string('tier');
            $table->unsignedBigInteger('agreed_amount_piasters');
            $table->string('currency', 3);
            $table->string('status');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('grace_starts_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('is_prepaid_trial_term')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('revised_from_period_id')
                ->nullable()
                ->constrained('subscription_periods')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['billing_account_id', 'status']);
            $table->index(['billing_account_id', 'starts_at', 'ends_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_periods');
    }
};
