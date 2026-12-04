<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('business.starter_monthly_price_piasters', 50000);
        $this->migrator->add('business.growth_monthly_price_piasters', 100000);
        $this->migrator->add('business.subscription_grace_duration_hours', 72);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('business.starter_monthly_price_piasters');
        $this->migrator->deleteIfExists('business.growth_monthly_price_piasters');
        $this->migrator->deleteIfExists('business.subscription_grace_duration_hours');
    }
};
