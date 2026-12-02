<?php

namespace App\Enums\Onboarding;

enum OwnerInvitationStatus: string
{
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    case SUPERSEDED = 'superseded';
}
