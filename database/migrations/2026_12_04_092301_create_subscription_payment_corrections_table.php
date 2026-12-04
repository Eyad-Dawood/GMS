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
        Schema::create('subscription_payment_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_payment_id')->constrained()->cascadeOnDelete()->unique();
            $table->foreignId('subscription_period_id')->constrained()->cascadeOnDelete();
            $table->string('correction_reference', 191)->unique();
            $table->text('reason');
            $table->foreignId('corrected_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('corrected_at');
            $table->string('resulting_status');
            $table->string('resulting_tier');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_payment_corrections');
    }
};
