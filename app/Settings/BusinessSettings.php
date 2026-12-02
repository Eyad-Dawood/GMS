<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class BusinessSettings extends Settings
{
    // Add your business settings properties here, e.g.:
    // public int $max_items_per_user;

    public static function group(): string
    {
        return 'business';
    }
}
