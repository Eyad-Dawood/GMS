<?php

namespace App\DTOs\Onboarding;

use App\Models\Gym;
use App\Models\OwnerInvitation;

final readonly class OwnerInvitationInspectionResult
{
    public function __construct(
        public OwnerInvitation $invitation,
        public bool $replayed = false,
        public ?Gym $gym = null,
    ) {}
}
