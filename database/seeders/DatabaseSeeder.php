<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Initial platform authority is provisioned privately via `php artisan gms:provision-super-admin` (U06),
     * so no default accounts are seeded.
     */
    public function run(): void {}
}
