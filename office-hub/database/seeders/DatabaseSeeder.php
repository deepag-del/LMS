<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Production: nothing seeded; create the first admin with `php artisan hub:admin`. */
    public function run(): void
    {
        if (app()->environment('local', 'testing') || $this->command?->confirm('Load DEMO data (fake people and money)?', false)) {
            $this->call(DemoSeeder::class);
        }
    }
}
