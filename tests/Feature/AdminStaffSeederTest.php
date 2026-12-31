<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminStaffSeeder;
use Database\Seeders\StaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminStaffSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_deployment_promotes_all_requested_admins_without_resetting_passwords_or_departments(): void
    {
        config(['warehouse.staff_initial_password' => 'fixture-password']);
        $this->seed(StaffSeeder::class);
        $user = User::where('staff_number', '0406')->firstOrFail();
        $department = $user->department;
        $user->update(['password' => 'personal-password', 'must_change_password' => false]);
        $this->seed(AdminStaffSeeder::class);
        $this->seed(AdminStaffSeeder::class);
        $this->assertSame(6, User::whereIn('staff_number', ['0406', '0402', '0227', '0399', '0300', '0400'])->where('role', 'admin')->count());
        $this->assertSame($department, $user->fresh()->department);
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('personal-password', $user->fresh()->password));
        $this->assertSame('staff', User::where('staff_number', '0042')->firstOrFail()->role);
    }
}
