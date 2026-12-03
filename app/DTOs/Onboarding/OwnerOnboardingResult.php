<?php

namespace App\DTOs\Onboarding;

use App\Models\Gym;
use App\Models\OwnerInvitation;
use App\Models\User;

final readonly class OwnerOnboardingResult
{
    public function __construct(
        public Gym $gym,
        public User $owner,
        public OwnerInvitation $invitation,
        public bool $replayed = false,
    ) {}
}
