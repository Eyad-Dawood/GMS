<?php

declare(strict_types=1);

return [
    'email_subject' => 'You are invited to open :gym on GMS',
    'email_intro' => 'You have been invited to set up :gym on the Gym Management System (GMS).',
    'email_reference' => 'Onboarding reference: #:id',
    'email_action' => 'Accept Invitation & Start 14-Day Trial',
    'email_expires' => 'This single-use invitation link expires at :expires_at.',
    'email_ignore' => 'If you did not expect this invitation, you can safely ignore this email.',

    'email_already_registered' => 'An account with this email address already exists.',
    'gym_slug_conflict' => 'Unable to assign a unique gym identifier right now. Please try again.',
    'invitation_expired' => 'This invitation link has expired.',
    'invitation_superseded' => 'This invitation link has been superseded by a newer invitation.',
    'invitation_unavailable' => 'This invitation link is no longer available.',
    'invitation_already_accepted' => 'This invitation has already been accepted and cannot be reissued.',
    'invitation_already_completed' => 'Onboarding for this invitation is already complete.',
    'invitation_sent' => 'Owner invitation sent to :email.',
    'invitation_reissued' => 'A fresh invitation link has been sent to :email. Any previous link is now invalid.',
    'onboarding_completed' => 'Your gym and 14-day trial are now active.',
];
