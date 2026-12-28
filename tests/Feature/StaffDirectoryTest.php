<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\StaffMember;
use App\Models\User;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['username' => $role, 'role' => $role === 'admin' ? 'admin' : 'hod', 'department' => $role === 'admin' ? null : $role]);
    }

    private function details(): array
    {
        return ['name' => 'Fixture Staff Member', 'designation' => 'Executive', 'phone' => '+960 7771234', 'email' => 'ali@example.test', 'active' => true];
    }

    public function test_staff_contacts_are_saved_by_their_department_and_visible_to_every_logged_in_role(): void
    {
        $this->actingAs($this->user('production'))->post('/staff/production/members', $this->details())->assertRedirect();
        $this->assertDatabaseHas('staff_members', ['department' => 'production', 'name' => 'Fixture Staff Member', 'designation' => 'Executive', 'phone' => '+960 7771234', 'email' => 'ali@example.test', 'active' => true]);
        foreach (['operations', 'sales', 'admin'] as $role) {
            $this->actingAs($this->user($role))->get('/staff')->assertOk()->assertSee('Fixture Staff Member')->assertSee('Executive')->assertSee('+960 7771234')->assertSee('ali@example.test');
        }
        $this->post('/logout');
        $this->get('/staff')->assertRedirect('/login');
    }

    public function test_cross_department_creation_update_and_department_transfer_are_rejected(): void
    {
        $record = StaffMember::create(['department' => 'sales', 'name' => 'Sales staff', 'normalized_name' => 'sales staff']);
        $this->actingAs($this->user('production'));
        $this->post('/staff/sales/members', $this->details())->assertForbidden();
        $this->put('/staff/members/'.$record->id, [...$this->details(), 'department' => 'production'])->assertForbidden();
        $this->actingAs($this->user('admin'))->put('/staff/members/'.$record->id, [...$this->details(), 'department' => 'production'])->assertRedirect();
        $this->assertSame('sales', $record->fresh()->department);
    }

    public function test_duplicate_names_and_invalid_contact_fields_do_not_create_bad_records(): void
    {
        $this->actingAs($this->user('production'));
        $this->post('/staff/production/members', $this->details())->assertRedirect();
        $this->post('/staff/production/members', [...$this->details(), 'name' => 'FIXTURE STAFF MEMBER'])->assertSessionHasErrors('normalized_name');
        $this->post('/staff/production/members', [...$this->details(), 'name' => 'Other', 'email' => 'not an email', 'phone' => 'javascript:bad'])->assertSessionHasErrors(['email', 'phone']);
        $this->assertDatabaseCount('staff_members', 1);
    }

    public function test_inactive_records_and_contacts_are_retained_and_active_names_seed_attendance(): void
    {
        $this->actingAs($this->user('production'))->post('/staff/production/members', $this->details())->assertRedirect();
        $member = StaffMember::first();
        $this->get('/')->assertOk()->assertSee('Fixture Staff Member');
        $this->put('/staff/members/'.$member->id, [...$this->details(), 'active' => false])->assertRedirect();
        $this->assertDatabaseHas('staff_members', ['id' => $member->id, 'active' => false, 'phone' => '+960 7771234']);
        $this->get('/staff')->assertOk()->assertSee('Inactive')->assertSee('Fixture Staff Member');
        $this->get('/?date='.today()->addDay()->format('Y-m-d'))->assertOk()->assertDontSee('value="Fixture Staff Member"', false);
    }

    public function test_renaming_staff_updates_current_rosters_without_losing_attendance_or_rewriting_history(): void
    {
        $this->actingAs($this->user('production'))->post('/staff/production/members', $this->details());
        foreach ([today(), today()->subDay()] as $date) {
            $data = BoardSchema::empty('production');
            $data['roster']['rows'][0] = ['Fixture Staff Member', 'P', 'Harvest', '', '', '', '', '', ''];
            DepartmentBoard::create(['date' => $date->format('Y-m-d'), 'department' => 'production', 'data' => $data]);
        }
        $this->put('/staff/members/'.StaffMember::first()->id, [...$this->details(), 'name' => 'Fixture Renamed Member'])->assertRedirect();
        $current = DepartmentBoard::whereDate('date', today())->first();
        $previous = DepartmentBoard::whereDate('date', today()->subDay())->first();
        $this->assertSame(['Fixture Renamed Member', 'P', 'Harvest'], array_slice($current->data['roster']['rows'][0], 0, 3));
        $this->assertSame(2, $current->version);
        $this->assertSame('Fixture Staff Member', $previous->data['roster']['rows'][0][0]);
    }
}
