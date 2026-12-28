<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Artisan::call('warehouse:accounts') !== 0) {
            throw new \RuntimeException(Artisan::output());
        }
    }
}
