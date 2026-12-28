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

    public function test_phonebook_sorts_names_alphabetically_across_departments(): void
    {
        $last = StaffMember::create(['name' => 'Zulu Fixture', 'normalized_name' => 'zulu fixture', 'department' => 'production']);
        $first = StaffMember::create(['name' => 'Alpha Fixture', 'normalized_name' => 'alpha fixture', 'department' => 'sales']);
        $middle = StaffMember::create(['name' => 'beta Fixture', 'normalized_name' => 'beta fixture', 'department' => 'operations']);
        $this->actingAs($this->user('admin'))->get('/staff')->assertOk()
            ->assertViewHas('members', fn ($members) => $members->modelKeys() === [$first->id, $middle->id, $last->id]);
    }

    public function test_alphabet_shortcuts_filter_across_departments_and_validate_the_initial(): void
    {
        $match = StaffMember::create(['name' => 'Alpha Fixture', 'normalized_name' => 'alpha fixture', 'department' => 'sales']);
        StaffMember::create(['name' => 'beta Fixture', 'normalized_name' => 'beta fixture', 'department' => 'production']);
        $other = StaffMember::create(['name' => '123 Fixture', 'normalized_name' => '123 fixture', 'department' => 'sales']);
        $this->actingAs($this->user('admin'))->get('/staff?letter=A', ['X-Directory-Partial' => '1'])->assertOk()
            ->assertViewHas('members', fn ($members) => $members->modelKeys() === [$match->id]);
        $this->get('/staff?letter=A&department=production', ['X-Directory-Partial' => '1'])->assertOk()->assertSee('No staff found');
        $this->get('/staff?letter=%23', ['X-Directory-Partial' => '1'])->assertOk()
            ->assertViewHas('members', fn ($members) => $members->modelKeys() === [$other->id]);
        $this->getJson('/staff?letter=invalid')->assertUnprocessable()->assertJsonValidationErrors('letter');
    }

    public function test_live_search_searches_all_contacts_and_pagination_preserves_filters(): void
    {
        for ($number = 1; $number <= 31; $number++) {
            $name = sprintf('Fixture colleague %02d', $number);
            StaffMember::create(['name' => $name, 'normalized_name' => mb_strtolower($name), 'department' => 'production', 'staff_number' => str_pad((string) $number, 4, '0', STR_PAD_LEFT), 'phone' => '+960 7771234', 'email' => 'fixture@example.test']);
        }
        $this->actingAs($this->user('admin'))->get('/staff?q=Fixture&department=production&letter=F')->assertOk()
            ->assertSee('Staff directory pages')->assertSee('aria-current="page"', false)
            ->assertSee('q=Fixture', false)->assertSee('department=production', false)->assertSee('letter=F', false)->assertSee('page=2', false)
            ->assertViewHas('members', fn ($members) => $members->count() === 30);
        $this->get('/staff?q=Fixture&department=production&letter=F&page=2', ['X-Directory-Partial' => '1'])->assertOk()
            ->assertSee('Fixture colleague 31')->assertDontSee('Application navigation')
            ->assertViewHas('members', fn ($members) => $members->count() === 1);
        $this->get('/staff?q=0031', ['X-Directory-Partial' => '1'])->assertOk()
            ->assertSee('Fixture colleague 31')->assertViewHas('members', fn ($members) => $members->count() === 1);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'department' => 'sales']))
            ->get('/staff?q=0031', ['X-Directory-Partial' => '1'])->assertOk()->assertSee('Fixture colleague 31')
            ->assertDontSee('+960 7771234')->assertDontSee('fixture@example.test')->assertDontSee('Manage contact');
        $this->get('/staff?q=7771234', ['X-Directory-Partial' => '1'])->assertOk()->assertSee('No staff found');
    }

    public function test_search_matches_partial_names_staff_ids_and_formatted_phone_numbers(): void
    {
        $member = StaffMember::create([...$this->details(), 'normalized_name' => 'fixture staff member', 'department' => 'production', 'staff_number' => '0046']);
        StaffMember::create(['name' => 'Unrelated Colleague', 'normalized_name' => 'unrelated colleague', 'department' => 'sales', 'staff_number' => '0099', 'phone' => '+960 7000000']);
        $this->actingAs($this->user('admin'));

        foreach (['fixture staff member', '  StAfF MeM  ', '0046', '46', '7771234', '+960 (777) 1234', '777-1234'] as $search) {
            $this->get('/staff?'.http_build_query(['q' => $search]))->assertOk()
                ->assertViewHas('members', fn ($members) => $members->modelKeys() === [$member->id]);
        }

        foreach ([['q' => '%'], ['q' => '_'], ['q' => '7771234', 'department' => 'sales']] as $filters) {
            $this->get('/staff?'.http_build_query($filters))->assertOk()
                ->assertViewHas('members', fn ($members) => $members->isEmpty());
        }
    }

    public function test_basic_staff_can_search_names_and_ids_without_searching_private_contacts(): void
    {
        $member = StaffMember::create([...$this->details(), 'normalized_name' => 'fixture staff member', 'department' => 'production', 'staff_number' => '0046']);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'department' => 'sales']));

        foreach (['staff mem', '0046'] as $search) {
            $this->get('/staff?'.http_build_query(['q' => $search]))->assertOk()
                ->assertViewHas('members', fn ($members) => $members->modelKeys() === [$member->id])
                ->assertDontSee('+960 7771234')->assertDontSee('ali@example.test')
                ->assertDontSee('id="staff-sales"', false);
        }

        foreach (['7771234', '+960 (777) 1234', 'ali@example.test'] as $search) {
            $this->get('/staff?'.http_build_query(['q' => $search]))->assertOk()
                ->assertViewHas('members', fn ($members) => $members->isEmpty())
                ->assertSee('No staff found')->assertDontSee('id="staff-sales"', false);
        }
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
        $this->get('/production')->assertOk()->assertSee('Fixture Staff Member');
        $this->put('/staff/members/'.$member->id, [...$this->details(), 'active' => false])->assertRedirect();
        $this->assertDatabaseHas('staff_members', ['id' => $member->id, 'active' => false, 'phone' => '+960 7771234']);
        $this->get('/staff')->assertOk()->assertSee('Inactive')->assertSee('Fixture Staff Member');
        $this->get('/production?date='.today()->addDay()->format('Y-m-d'))->assertOk()->assertDontSee('value="Fixture Staff Member"', false);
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

    public function test_staff_excluded_from_daily_attendance_are_hidden_from_current_rosters_without_erasing_history(): void
    {
        StaffMember::create([...$this->details(), 'normalized_name' => 'fixture staff member', 'department' => 'production', 'on_daily_board' => false]);
        foreach ([today(), today()->subDay()] as $date) {
            $data = BoardSchema::empty('production');
            $data['roster']['rows'][0] = ['Fixture Staff Member', 'P', 'Earlier assignment', '', '', '', '', '', ''];
            DepartmentBoard::create(['date' => $date->format('Y-m-d'), 'department' => 'production', 'data' => $data]);
        }
        $this->actingAs($this->user('admin'))->get('/production')->assertOk()
            ->assertViewHas('sections', fn ($sections) => ! collect($sections['production']['data']['roster']['rows'])->contains(fn ($row) => $row[0] === 'Fixture Staff Member'));
        $this->get('/production?date='.today()->subDay()->format('Y-m-d'))->assertOk()
            ->assertViewHas('sections', fn ($sections) => $sections['production']['data']['roster']['rows'][0][0] === 'Fixture Staff Member');
        $this->assertSame('Earlier assignment', DepartmentBoard::whereDate('date', today())->first()->data['roster']['rows'][0][2]);
        $this->assertDatabaseHas('staff_members', ['name' => 'Fixture Staff Member', 'active' => true]);
    }
}
