<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Production gets masters only. Demonstration people are a separate, explicit seeder. */
    public function run(): void
    {
        $this->call(MasterSeeder::class);
    }
}
