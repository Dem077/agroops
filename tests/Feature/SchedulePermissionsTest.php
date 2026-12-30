<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\User;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_designated_staff_account_can_save_only_its_department_schedule(): void
    {
        foreach (['0098' => 'production', '0092' => 'production', '0187' => 'sales', '0042' => 'operations'] as $number => $department) {
            $number = (string) $number;
            $user = User::factory()->create(['staff_number' => $number, 'username' => $number, 'department' => $department]);
            $this->actingAs($user);
            $data = BoardSchema::empty($department);
            $data['roster']['rows'][0] = ['Assigned staff', 'P', 'Prepare crates', '', '', '', '', '', ''];
            $version = DepartmentBoard::where('department', $department)->value('version') ?? 0;
            $this->putJson("/boards/2026-12-28/$department/schedule", ['version' => $version, 'data' => $data])
                ->assertOk()->assertJsonPath('version', $version + 1);
            $this->assertSame($data['roster'], DepartmentBoard::where('department', $department)->firstOrFail()->data['roster']);
            $this->get('/?department='.$department.'&date=2026-12-28')->assertOk()
                ->assertSee('name="data[roster][rows][0][2]"', false)
                ->assertSee('action="'.route('board.schedule', ['2026-12-28', $department]).'"', false)
                ->assertSee('data-save-button', false)
                ->assertDontSee('name="data[tables][inventory][rows][0][0]"', false);
            $this->putJson("/boards/2026-12-28/$department", ['version' => $version + 1, 'data' => $data])->assertForbidden();
            foreach (array_keys(BoardSchema::DEPARTMENTS) as $other) {
                if ($other !== $department) {
                    $this->putJson("/boards/2026-12-28/$other/schedule", ['version' => 0, 'data' => BoardSchema::empty($other)])->assertForbidden();
                }
            }
        }
    }

    public function test_shared_logins_and_other_staff_cannot_change_schedules_but_can_save_department_records(): void
    {
        foreach (array_keys(BoardSchema::DEPARTMENTS) as $department) {
            $data = BoardSchema::empty($department);
            $data['roster']['rows'][0] = ['Protected assignment', 'P', 'Prepare crates', '', '', '', '', '', ''];
            $board = DepartmentBoard::create(['date' => '2026-12-28', 'department' => $department, 'data' => $data, 'version' => 1]);
            $shared = User::factory()->create(['username' => $department, 'role' => 'hod', 'department' => $department]);
            $this->actingAs($shared)->get('/?department='.$department.'&date=2026-12-28')->assertOk()
                ->assertSee('Protected assignment')->assertSee('data-save-button', false)
                ->assertDontSee('name="data[roster][rows][0][2]"', false);
            $changed = $data;
            $changed['roster']['rows'][0][2] = 'Unauthorized assignment';
            $this->putJson("/boards/2026-12-28/$department/schedule", ['version' => 1, 'data' => $changed])->assertForbidden();
            $this->putJson("/boards/2026-12-28/$department", ['version' => 1, 'data' => $changed])->assertForbidden();
            $this->assertSame($data, $board->fresh()->data);
            unset($data['roster']);
            $data['note'] = 'Department update';
            $this->putJson("/boards/2026-12-28/$department", ['version' => 1, 'data' => $data])->assertOk();
            $this->assertSame('Prepare crates', $board->fresh()->data['roster']['rows'][0][2]);
            $this->assertSame('Department update', $board->fresh()->data['note']);
        }
        foreach ([
            ['name' => 'Adam Adheel', 'department' => 'production'],
            ['name' => 'Ali Waheed', 'department' => 'production', 'staff_number' => '0303'],
            ['role' => 'admin', 'department' => null],
            ['staff_number' => '0098', 'department' => 'sales'],
            ['staff_number' => '0092', 'department' => 'production', 'active' => false],
            ['staff_number' => '0042', 'department' => 'operations', 'approved_at' => null],
        ] as $attributes) {
            $this->actingAs(User::factory()->create($attributes));
            foreach (array_keys(BoardSchema::DEPARTMENTS) as $department) {
                $this->putJson("/boards/2026-12-28/$department/schedule", ['version' => 0, 'data' => BoardSchema::empty($department)])->assertForbidden();
            }
        }
        $admin = User::factory()->create(['role' => 'admin']);
        $board = DepartmentBoard::where('department', 'production')->firstOrFail();
        $data = $board->data;
        $data['roster']['rows'][0][2] = 'Admin attempted assignment';
        $this->actingAs($admin)->putJson('/boards/2026-12-28/production', ['version' => $board->version, 'data' => $data])->assertForbidden();
        $this->assertSame('Prepare crates', $board->fresh()->data['roster']['rows'][0][2]);
    }

    public function test_schedule_save_preserves_other_records_rejects_invalid_input_and_stale_writes(): void
    {
        $data = BoardSchema::empty('sales');
        $data['metrics'][0] = '2500';
        $data['note'] = 'Keep this note';
        $data['tables']['orders']['rows'][0][0] = 'Existing buyer';
        $board = DepartmentBoard::create(['date' => '2026-12-28', 'department' => 'sales', 'data' => $data, 'version' => 1]);
        $this->actingAs(User::factory()->create(['staff_number' => '0187', 'department' => 'sales']));
        $payload = ['version' => 1, 'data' => ['roster' => $data['roster']]];
        $payload['data']['roster']['rows'][0] = ['Sales staff', 'P', 'Call buyer', '', '', '', '', '', ''];
        $payload['data']['metrics'] = array_fill(0, 6, '999');
        $this->putJson('/boards/2026-12-28/sales/schedule', $payload)->assertOk();
        $this->assertSame([...$data, 'roster' => $payload['data']['roster']], $board->fresh()->data);
        $payload['data']['roster']['rows'][0][2] = 'Stale change';
        $this->putJson('/boards/2026-12-28/sales/schedule', $payload)->assertConflict();
        $this->assertSame('Call buyer', $board->fresh()->data['roster']['rows'][0][2]);
        $payload['version'] = 2;
        $payload['data']['roster']['rows'][0][1] = 'X';
        $this->putJson('/boards/2026-12-28/sales/schedule', $payload)->assertUnprocessable()->assertJsonValidationErrors('data.roster.rows.0.1');
        $this->putJson('/boards/not-a-date/sales/schedule', $payload)->assertUnprocessable();
        $this->putJson('/boards/2026-12-28/sales/schedule', ['version' => 2])->assertUnprocessable()->assertJsonValidationErrors('data.roster');
        $this->assertSame(2, $board->fresh()->version);
    }

    public function test_save_button_supports_a_normal_form_submission_without_javascript(): void
    {
        $user = User::factory()->create(['role' => 'hod', 'department' => 'production']);
        $data = BoardSchema::empty('production');
        unset($data['roster']);
        $data['tables']['forecast']['rows'] = [['Island farmer', 'Papaya', '50', '2026-12-28', '', 'Planner']];
        $this->actingAs($user)->from('/production?date=2026-12-28')
            ->put('/boards/2026-12-28/production', ['version' => 0, 'data' => $data])
            ->assertRedirect('/production?date=2026-12-28')->assertSessionHas('status', 'Department saved.');
        $this->assertSame('Island farmer', DepartmentBoard::firstOrFail()->data['tables']['forecast']['rows'][0][0]);
    }
}
