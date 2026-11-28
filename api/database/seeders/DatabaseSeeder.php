<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(InterestSeeder::class);

        // Demo accounts and posts are for local development only.
        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
