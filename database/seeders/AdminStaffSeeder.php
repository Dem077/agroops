<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminStaffSeeder extends Seeder
{
    public function run(): void
    {
        User::whereIn('staff_number', ['0406', '0402', '0227', '0399', '0300', '0400'])
            ->update(['role' => 'admin', 'active' => true, 'approved_at' => now()]);
    }
}
