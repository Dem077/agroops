<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\User;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_update_own_department_records_but_not_attendance_or_other_departments(): void
    {
        foreach (array_keys(BoardSchema::DEPARTMENTS) as $department) {
            $user = User::factory()->create(['department' => $department]);
            $data = BoardSchema::empty($department);
            $data['roster']['rows'][0] = ['Staff name', 'P', 'Assigned task', '', '', '', '', '', ''];
            $board = DepartmentBoard::create(['date' => '2026-12-30', 'department' => $department, 'data' => $data, 'version' => 1]);
            $this->actingAs($user);
            $payload = $data;
            unset($payload['roster']);
            $payload['note'] = 'Personal department update';
            $this->putJson("/boards/2026-12-30/$department", ['version' => 1, 'data' => $payload])->assertOk();
            $this->assertSame($data['roster'], $board->fresh()->data['roster']);
            $payload['roster'] = $data['roster'];
            $payload['roster']['rows'][0][1] = 'A';
            $this->putJson("/boards/2026-12-30/$department", ['version' => 2, 'data' => $payload])->assertForbidden();
            $this->put('/staff/'.$department, ['date' => '2026-12-30', 'names' => 'Replacement'])->assertForbidden();
            foreach (array_keys(BoardSchema::DEPARTMENTS) as $other) {
                if ($other !== $department) {
                    $this->putJson("/boards/2026-12-30/$other", ['version' => 0, 'data' => BoardSchema::empty($other)])->assertForbidden();
                }
            }
        }
    }
}
