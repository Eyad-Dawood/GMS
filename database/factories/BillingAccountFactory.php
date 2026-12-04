<?php

namespace Database\Factories;

use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\BillingAccount;
use App\Models\User;
use App\Settings\BusinessSettings;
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
        $startsAt = now()->toImmutable()->utc();

        return [
            'name' => fake()->company().' Gym',
            'billing_contact_user_id' => null,
            'subscription_tier' => SubscriptionTier::STARTER->value,
            'subscription_status' => SubscriptionStatus::TRIALING->value,
            'negotiated_enterprise_price_piasters' => null,
            'trial_starts_at' => $startsAt,
            'trial_ends_at' => $startsAt->addHours(app(BusinessSettings::class)->gym_trial_duration_hours),
            'billing_anchor_day' => null,
            'billing_anchor_time' => null,
            'scheduled_tier' => null,
            'scheduled_tier_requested_by_user_id' => null,
            'scheduled_tier_requested_at' => null,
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

    /**
     * Set the negotiated monthly Enterprise price in piasters.
     */
    public function enterprisePrice(int $piasters): static
    {
        return $this->state(fn (array $attributes) => [
            'subscription_tier' => SubscriptionTier::ENTERPRISE->value,
            'negotiated_enterprise_price_piasters' => $piasters,
        ]);
    }

    /**
     * Assign the designated billing contact user.
     */
    public function withBillingContact(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'billing_contact_user_id' => $user->id,
        ]);
    }

    /**
     * Set an already-expired trial ending a given number of hours ago while preserving the configured trial length.
     */
    public function expiredTrial(int $hoursAgo = 1): static
    {
        $trialHours = app(BusinessSettings::class)->gym_trial_duration_hours;
        $endsAt = now()->toImmutable()->utc()->subHours($hoursAgo);

        return $this->state(fn (array $attributes) => [
            'trial_starts_at' => $endsAt->subHours($trialHours),
            'trial_ends_at' => $endsAt,
        ]);
    }
}
