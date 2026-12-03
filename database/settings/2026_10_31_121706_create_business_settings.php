<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('business.owner_invitation_expiry_hours', 48);
        $this->migrator->add('business.gym_trial_duration_hours', 336);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('business.owner_invitation_expiry_hours');
        $this->migrator->deleteIfExists('business.gym_trial_duration_hours');
    }
};
