<?php

namespace Tests\Feature;

use App\Models\BoardMetadata;
use App\Models\DepartmentBoard;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\BoardStore;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['username' => $role, 'role' => $role === 'admin' ? 'admin' : 'hod', 'department' => $role === 'admin' ? null : $role, 'name' => ucfirst($role), 'password' => 'test-password']);
    }

    public function test_login_logout_and_profile_registration_page(): void
    {
        $user = $this->user('production');
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Show password')->assertSee('current-password');
        $this->post('/login', ['username' => ' Production ', 'password' => 'test-password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/register')->assertOk()->assertSee('Admin will approve');
        $this->post('/register')->assertSessionHasErrors(['name', 'username', 'email', 'password']);
    }

    public function test_failed_login_is_throttled(): void
    {
        $this->user('production');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', ['username' => 'production', 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/login', ['username' => 'production', 'password' => 'test-password'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertGuest();
    }

    public function test_every_department_can_view_all_other_departments(): void
    {
        $date = today()->format('Y-m-d');
        foreach (BoardSchema::DEPARTMENTS as $role => $title) {
            $data = BoardSchema::empty($role);
            $data['roster']['rows'][0][0] = "$title visible staff";
            DepartmentBoard::create(['department' => $role, 'date' => $date, 'data' => $data, 'version' => 1]);
        }
        foreach (['production', 'operations', 'sales', 'admin'] as $role) {
            $this->actingAs($this->user($role));
            foreach (BoardSchema::DEPARTMENTS as $department => $title) {
                $response = $this->get('/?department='.$department.'&date='.$date);
                $response->assertOk()->assertSee($title.' visible staff')->assertSee('manifest.webmanifest')->assertSee('mobile-nav');
                foreach (BoardSchema::DEPARTMENTS as $other => $otherTitle) {
                    if ($other !== $department) {
                        $response->assertDontSee($otherTitle.' visible staff');
                    }
                }
            }
        }
    }

    public function test_overview_defaults_to_production_with_separate_department_navigation(): void
    {
        $this->actingAs($this->user('admin'))->get('/')->assertOk()
            ->assertSee('Harvest calendar')->assertSee('aria-label="Departments"', false)
            ->assertDontSee('Operations staff / hourly assignments')->assertDontSee('Sales staff / hourly assignments')
            ->assertDontSee('data-menu-toggle')->assertDontSee('From Production');
        $this->getJson('/?department=all')->assertUnprocessable()->assertJsonValidationErrors('department');
    }

    public function test_read_only_empty_tables_are_compact_and_recorded_rows_remain_visible(): void
    {
        $data = BoardSchema::empty('operations');
        $data['tables']['inventory']['rows'][1][0] = 'Recorded papaya stock';
        DepartmentBoard::create(['department' => 'operations', 'date' => today()->format('Y-m-d'), 'data' => $data, 'version' => 1]);

        $this->actingAs($this->user('production'))->get('/?department=operations')
            ->assertOk()
            ->assertSee('Recorded papaya stock')
            ->assertSee('No entries recorded.')
            ->assertDontSee('name="data[roster][rows][0][0]"', false);

        $this->actingAs($this->user('admin'))->get('/?department=operations')
            ->assertOk()
            ->assertSee('Recorded papaya stock')
            ->assertSee('name="data[tables][inventory][rows][1][0]"', false);
    }

    public function test_server_enforces_department_and_admin_permissions(): void
    {
        $date = today()->format('Y-m-d');
        foreach (['production', 'operations', 'sales', 'admin'] as $role) {
            $this->actingAs($this->user($role));
            foreach (BoardSchema::DEPARTMENTS as $department => $title) {
                $data = BoardSchema::empty($department);
                $data['note'] = "$role edited $department";
                unset($data['roster']);
                $version = DepartmentBoard::where('date', $date)->where('department', $department)->value('version') ?? 0;
                $response = $this->putJson("/boards/$date/$department", ['version' => $version, 'data' => $data, 'role' => 'admin']);
                if ($role === 'admin' || $role === $department) {
                    $response->assertOk()->assertJsonPath('version', $version + 1);
                } else {
                    $response->assertForbidden();
                }
            }
            $metaVersion = BoardMetadata::where('date', $date)->value('version') ?? 0;
            $response = $this->putJson("/boards/$date/metadata", ['version' => $metaVersion, 'site' => 'Main', 'duty_lead' => 'Lead']);
            if ($role === 'admin') {
                $response->assertOk();
            } else {
                $response->assertForbidden();
            }
        }
        $this->assertDatabaseCount('department_boards', 3);
    }

    public function test_staff_lists_persist_and_populate_new_days_without_rewriting_history(): void
    {
        $user = $this->user('production');
        $this->actingAs($user);
        $this->put('/staff/production', ['date' => today()->format('Y-m-d'), 'names' => " Ali \nSara\nali\n"])->assertRedirect();
        $this->assertDatabaseCount('staff_members', 2);
        $this->get('/production?date='.today()->addDay()->format('Y-m-d'))->assertOk()->assertSee('Ali')->assertSee('Sara');
        $this->put('/staff/sales', ['date' => today()->format('Y-m-d'), 'names' => 'Cannot add'])->assertForbidden();
        $data = BoardSchema::empty('production');
        $data['roster']['rows'][0] = ['Former staff', 'P', 'Harvest', '', '', '', '', '', ''];
        DepartmentBoard::create(['date' => today()->subDay()->format('Y-m-d'), 'department' => 'production', 'data' => $data]);
        $view = app(BoardStore::class)->view(today()->subDay()->format('Y-m-d'));
        $this->assertSame($data['roster']['rows'], $view['sections']['production']['data']['roster']['rows']);
        $this->put('/staff/production', ['date' => today()->format('Y-m-d'), 'names' => 'Sara'])->assertRedirect();
        $this->assertDatabaseHas('staff_members', ['name' => 'Ali', 'active' => false]);
        $this->assertSame('Former staff', DepartmentBoard::first()->data['roster']['rows'][0][0]);
    }

    public function test_stale_writes_are_rejected_instead_of_overwriting_another_device(): void
    {
        $this->actingAs($this->user('sales'));
        $date = today()->format('Y-m-d');
        $data = BoardSchema::empty('sales');
        $this->putJson("/boards/$date/sales", ['version' => 0, 'data' => $data])->assertOk()->assertJsonPath('version', 1);
        $data['metrics'][0] = '100';
        $this->putJson("/boards/$date/sales", ['version' => 1, 'data' => $data])->assertOk()->assertJsonPath('version', 2);
        $data['metrics'][0] = '999';
        $this->putJson("/boards/$date/sales", ['version' => 1, 'data' => $data])->assertConflict();
        $this->assertSame('100', DepartmentBoard::first()->data['metrics'][0]);
        $this->putJson("/boards/$date/sales", ['version' => 0, 'data' => $data])->assertConflict();
    }

    public function test_invalid_attendance_and_foreign_modules_are_rejected(): void
    {
        $this->actingAs($this->user('production'));
        $date = today()->format('Y-m-d');
        $data = BoardSchema::empty('production');
        $data['roster']['rows'][0][1] = 'X';
        $this->putJson("/boards/$date/production", ['version' => 0, 'data' => $data])->assertUnprocessable();
        $data = BoardSchema::empty('production');
        $data['tables']['inventory'] = ['rows' => []];
        $this->putJson("/boards/$date/production", ['version' => 0, 'data' => $data])->assertUnprocessable();
        $this->assertDatabaseCount('department_boards', 0);
    }

    public function test_seven_dated_days_and_forecast_persistence(): void
    {
        $this->actingAs($this->user('production'));
        $days = BoardSchema::week('2026-12-28');
        $this->assertSame(['2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-03'], $days);
        $data = BoardSchema::empty('production');
        $data['tables']['forecast']['rows'] = [['Farmer', 'Papaya', '42', '2026-12-28', '2026-12-30T08:00', 'Ali']];
        $this->putJson('/boards/2026-12-28/production', ['version' => 0, 'data' => $data])->assertOk();
        $response = $this->get('/production?date=2026-12-28')->assertOk()->assertSee('Papaya')->assertSee('42');
        foreach ($days as $day) {
            $response->assertSee('data-forecast-day="'.$day.'"', false);
        }
        $this->assertSame('2026-12-28', BoardSchema::scheduledDate($data['tables']['forecast']['rows'][0]));
    }

    public function test_production_calendar_shares_notes_and_shows_staff_schedule_without_handover(): void
    {
        $date = today()->format('Y-m-d');
        $data = BoardSchema::empty('production');
        $data['note'] = 'Delivery team: prepare crates for the papaya harvest.';
        $data['roster']['rows'][0] = ['Retained attendance', 'P', 'Saved assignment', '', '', '', '', '', ''];
        $data['handoverRows'][0] = ['Production', 'Confirm boat booking', 'Planner', 'Tomorrow 08:00', 'To do'];
        DepartmentBoard::create(['date' => $date, 'department' => 'production', 'data' => $data, 'version' => 1]);
        $this->actingAs($this->user('production'));
        $this->get('/production')->assertOk()->assertDontSee('Production handover')->assertSee('Daily staff schedule')
            ->assertSee('Seven-day harvest calendar')->assertSee('Saved assignment')->assertDontSee('attendance-summary', false);
        $this->assertSame($data['roster']['rows'], DepartmentBoard::first()->data['roster']['rows']);

        $this->actingAs($this->user('sales'))->get('/')->assertOk()->assertSee($data['note'])->assertSee('/production');
        $this->get('/production')->assertOk()->assertSee($data['note'])->assertDontSee('Production handover')
            ->assertDontSee('name="production_note"', false);
        $this->putJson("/boards/$date/production", ['version' => 1, 'data' => $data])->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/production')->assertOk()->assertSee('name="production_note"', false);
    }

    public function test_seven_day_production_calendar_shows_only_harvest_dates(): void
    {
        $data = BoardSchema::empty('production');
        $data['tables']['forecast']['rows'] = [['Island source', 'Forecast papaya', '80', '2026-12-29', '2026-12-31T09:30', 'Planner']];
        DepartmentBoard::create(['department' => 'production', 'date' => '2026-12-28', 'data' => $data, 'version' => 1]);
        $response = $this->actingAs($this->user('sales'))->get('/production?date=2026-12-28')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $harvest = $xpath->query('//*[@data-work-day="2026-12-29"]')->item(0)->textContent;
        $arrival = $xpath->query('//*[@data-work-day="2026-12-31"]')->item(0)->textContent;
        $this->assertStringContainsString('Harvest', $harvest);
        $this->assertStringContainsString('Forecast papaya', $harvest);
        $this->assertStringNotContainsString('Arrival', $arrival);
        $this->assertStringNotContainsString('Forecast papaya', $arrival);
        $this->assertStringContainsString('80 kg', $harvest);
        $this->assertCount(7, $xpath->query('//*[@data-work-day]'));
    }

    public function test_production_plans_and_handover_continue_on_a_new_day_without_rewriting_history(): void
    {
        $data = BoardSchema::empty('production');
        $data['note'] = 'Prepare for tomorrow delivery';
        $data['tables']['forecast']['rows'] = [['Source', 'Papaya', '90', '2026-12-29', '2026-12-30T08:00', 'Planner']];
        $data['handoverRows'][0] = ['Production', 'Arrange unloading', 'Lead', '2026-12-30', 'To do'];
        DepartmentBoard::create(['department' => 'production', 'date' => '2026-12-28', 'data' => $data, 'version' => 3]);
        $view = app(BoardStore::class)->view('2026-12-29');
        $production = $view['sections']['production'];
        $this->assertNull($production['record']);
        $this->assertSame($data['tables'], $production['data']['tables']);
        $this->assertSame($data['note'], $production['data']['note']);
        $this->assertSame($data['handoverRows'], $production['data']['handoverRows']);
        $this->actingAs($this->user('production'))->putJson('/boards/2026-12-29/production', ['version' => 0, 'data' => $production['data']])->assertOk();
        $this->assertDatabaseCount('department_boards', 2);
        $this->assertSame(3, DepartmentBoard::whereDate('date', '2026-12-28')->first()->version);
    }

    public function test_handover_ownership_cannot_be_forged(): void
    {
        $this->actingAs($this->user('production'));
        $date = today()->format('Y-m-d');
        $data = BoardSchema::empty('production');
        $data['handoverRows'][0] = ['Sales', 'Harvest ready', 'Ali', 'Tomorrow', 'To do'];
        $this->putJson("/boards/$date/production", ['version' => 0, 'data' => $data])->assertOk();
        $this->assertSame('Production', DepartmentBoard::first()->data['handoverRows'][0][0]);
    }

    public function test_archiving_is_opt_in_idempotent_and_never_deletes_staff_or_boards(): void
    {
        $date = today()->subDays(22)->format('Y-m-d');
        DepartmentBoard::create(['date' => $date, 'department' => 'production', 'data' => BoardSchema::empty('production')]);
        StaffMember::create(['department' => 'production', 'name' => 'Ali', 'normalized_name' => 'ali']);
        $this->artisan('warehouse:archive')->assertSuccessful();
        $this->assertNull(DepartmentBoard::first()->archived_at);
        $this->artisan('warehouse:archive', ['--days' => 21, '--dry-run' => true])->assertSuccessful();
        $this->assertNull(DepartmentBoard::first()->archived_at);
        $this->artisan('warehouse:archive', ['--days' => 21])->assertSuccessful();
        $this->assertNotNull(DepartmentBoard::first()->archived_at);
        $this->artisan('warehouse:archive', ['--days' => 21])->assertSuccessful();
        $this->assertDatabaseCount('department_boards', 1);
        $this->assertDatabaseCount('staff_members', 1);
    }

    public function test_accounts_use_hashes_and_provisioning_does_not_reset_existing_passwords(): void
    {
        foreach (['admin', 'production', 'operations', 'sales'] as $role) {
            config(["warehouse.passwords.$role" => 'fixture-password']);
        }
        $this->artisan('warehouse:accounts')->assertSuccessful();
        $this->assertTrue(Hash::check('fixture-password', User::where('username', 'admin')->first()->password));
        config(['warehouse.passwords.admin' => 'replacement-password']);
        $this->artisan('warehouse:accounts')->assertSuccessful();
        $this->assertTrue(Hash::check('fixture-password', User::where('username', 'admin')->first()->password));
    }
}
