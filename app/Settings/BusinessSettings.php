<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class BusinessSettings extends Settings
{
    public int $owner_invitation_expiry_hours;

    public int $gym_trial_duration_hours;

    public static function group(): string
    {
        return 'business';
    }
}
