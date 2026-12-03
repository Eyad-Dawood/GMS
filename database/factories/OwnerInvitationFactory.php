<?php

namespace Database\Factories;

use App\Enums\Onboarding\OwnerInvitationStatus;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Services\Onboarding\OwnerInvitationService;
use App\Settings\BusinessSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnerInvitation>
 */
class OwnerInvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'gym_name' => fake()->company().' Gym',
            'token_hash' => app(OwnerInvitationService::class)->hashPlainToken(bin2hex(random_bytes(32))),
            'status' => OwnerInvitationStatus::PENDING->value,
            'invited_by_user_id' => User::factory()->superAdmin(),
            'expires_at' => now()->utc()->addHours(app(BusinessSettings::class)->owner_invitation_expiry_hours),
            'superseded_at' => null,
            'accepted_at' => null,
            'accepted_by_user_id' => null,
            'gym_id' => null,
            'billing_account_id' => null,
        ];
    }
}
