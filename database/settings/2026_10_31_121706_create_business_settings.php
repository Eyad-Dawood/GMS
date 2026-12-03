<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('business.owner_invitation_expiry_hours', 48);
        $this->migrator->add('business.gym_trial_duration_hours', 336);
        $this->migrator->add('business.starter_max_active_members', 150);
        $this->migrator->add('business.starter_max_trainers', 3);
        $this->migrator->add('business.starter_max_locations', 1);
        $this->migrator->add('business.growth_max_active_members', 500);
        $this->migrator->add('business.growth_max_trainers', 10);
        $this->migrator->add('business.growth_max_locations', 1);
        $this->migrator->add('business.enterprise_max_active_members', null);
        $this->migrator->add('business.enterprise_max_trainers', null);
        $this->migrator->add('business.enterprise_max_locations', null);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('business.owner_invitation_expiry_hours');
        $this->migrator->deleteIfExists('business.gym_trial_duration_hours');
        $this->migrator->deleteIfExists('business.starter_max_active_members');
        $this->migrator->deleteIfExists('business.starter_max_trainers');
        $this->migrator->deleteIfExists('business.starter_max_locations');
        $this->migrator->deleteIfExists('business.growth_max_active_members');
        $this->migrator->deleteIfExists('business.growth_max_trainers');
        $this->migrator->deleteIfExists('business.growth_max_locations');
        $this->migrator->deleteIfExists('business.enterprise_max_active_members');
        $this->migrator->deleteIfExists('business.enterprise_max_trainers');
        $this->migrator->deleteIfExists('business.enterprise_max_locations');
    }
};
