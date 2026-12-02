<?php

namespace Database\Factories;

use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillingAccount>
 */
class BillingAccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->utc();

        return [
            'name' => fake()->company().' Gym',
            'subscription_tier' => SubscriptionTier::STARTER->value,
            'trial_starts_at' => $startsAt,
            'trial_ends_at' => $startsAt->addHours(336),
        ];
    }

    /**
     * Set a specific subscription tier for the billing account.
     */
    public function tier(SubscriptionTier $tier): static
    {
        return $this->state(fn (array $attributes) => [
            'subscription_tier' => $tier->value,
        ]);
    }
}
