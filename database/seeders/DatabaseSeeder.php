<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Nothing but the demonstration is ever seeded, and only where it is switched on. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        config('clinic.demo_login') && $this->call(DemoSeeder::class);
    }
}
