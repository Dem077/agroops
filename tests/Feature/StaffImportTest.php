<?php

namespace Tests\Feature;

use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use ZipArchive;

class StaffImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_xlsx_import_pads_real_staff_numbers_maps_departments_and_preserves_existing_passwords(): void
    {
        config(['warehouse.staff_initial_password' => 'fixture-password']);
        $path = tempnam(sys_get_temp_dir(), 'staff-').'.xlsx';
        $rows = [['#', 'Staff No', '', 'Department', 'Designation', 'Contact', 'Work Location'], [1, 2, 'Alex Example', 'Production', 'Executive', 9607771234, 'Warehouse'], [2, 46, 'Farah Example', 'Finance & Accounts Department', 'Accountant', '9607771235/9607771236', 'Head Office'], [3, 407, 'Sam Example', 'Sales & Marketing', 'Manager', 9607771237, 'Warehouse']];
        $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $rowIndex => $row) {
            $xml .= '<row r="'.($rowIndex + 1).'">';
            foreach ($row as $column => $value) {
                $xml .= '<c r="'.chr(65 + $column).($rowIndex + 1).'" t="inlineStr"><is><t>'.htmlspecialchars((string) $value, ENT_XML1).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
        try {
            $this->artisan('warehouse:import-staff', ['file' => $path, '--dry-run' => true])->assertSuccessful();
            $this->assertDatabaseCount('users', 0);
            $this->artisan('warehouse:import-staff', ['file' => $path])->assertSuccessful();
            $this->assertDatabaseCount('users', 3);
            $this->assertDatabaseCount('staff_members', 3);
            $alex = User::where('username', '0002')->firstOrFail();
            $this->assertSame('0002', $alex->staff_number);
            $this->assertSame('staff', $alex->role);
            $this->assertTrue(Hash::check('fixture-password', $alex->password));
            $this->assertDatabaseHas('staff_members', ['staff_number' => '0046', 'department' => 'finance', 'phone' => '+9607771235 / +9607771236', 'on_daily_board' => false]);
            $this->assertSame(2, StaffMember::where('on_daily_board', true)->count());
            $alex->update(['password' => 'my-changed-password', 'must_change_password' => false]);
            $this->artisan('warehouse:import-staff', ['file' => $path])->assertSuccessful();
            $this->assertTrue(Hash::check('my-changed-password', $alex->fresh()->password));
            $this->post('/login', ['username' => '0002', 'password' => 'my-changed-password'])->assertRedirect('/');
            $this->assertAuthenticatedAs($alex);
            $this->post('/logout');
            $this->post('/login', ['username' => 'Alex Example', 'password' => 'my-changed-password'])->assertRedirect('/');
            $this->assertAuthenticatedAs($alex);
        } finally {
            unlink($path);
        }
    }

    public function test_personal_password_change_requires_the_current_password(): void
    {
        $user = User::factory()->create(['password' => 'starting-password']);
        $this->actingAs($user);
        $this->put('/profile/password', ['current_password' => 'incorrect', 'password' => 'new-personal-password', 'password_confirmation' => 'new-personal-password'])->assertSessionHasErrors('current_password');
        $this->put('/profile/password', ['current_password' => 'starting-password', 'password' => 'new-personal-password', 'password_confirmation' => 'new-personal-password'])->assertRedirect();
        $this->assertTrue(Hash::check('new-personal-password', $user->fresh()->password));
    }
}
