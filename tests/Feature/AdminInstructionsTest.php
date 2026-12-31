<?php

namespace Tests\Feature;

use App\Models\AdminInstruction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminInstructionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_instructions_appear_on_target_dashboards_and_completion_notifies_admin_0400_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'staff_number' => '0400']);
        $staff = User::factory()->create(['department' => 'production']);
        $this->actingAs($admin)->post('/admin/instructions', ['body' => 'Prepare the weekly dispatch area.', 'departments' => ['production', 'sales', 'operations']])->assertRedirect();
        $instruction = AdminInstruction::firstOrFail();
        foreach (['production', 'sales', 'operations'] as $department) {
            $this->actingAs($staff)->get('/?department='.$department)->assertOk()->assertSee('Prepare the weekly dispatch area.');
        }
        $this->post('/instructions/'.$instruction->id.'/sales/complete')->assertForbidden();
        $this->post('/instructions/'.$instruction->id.'/production/complete')->assertRedirect();
        $this->post('/instructions/'.$instruction->id.'/production/complete')->assertRedirect();
        $this->assertSame($staff->id, $instruction->fresh()->completions['production']['user_id']);
        $this->assertArrayNotHasKey('sales', $instruction->fresh()->completions);
        $this->assertSame(1, $admin->unreadNotifications()->count());
        $notification = $admin->unreadNotifications()->firstOrFail();
        $this->assertTrue($notification->data['completed']);
        $this->actingAs($admin)->post('/notifications/'.$notification->id.'/read')->assertRedirect('/admin/dashboard');
    }

    public function test_only_admins_can_create_instructions_and_untargeted_departments_cannot_complete_them(): void
    {
        $staff = User::factory()->create(['department' => 'production']);
        $this->actingAs($staff)->post('/admin/instructions', ['body' => 'Unauthorized note', 'departments' => ['production']])->assertForbidden();
        $instruction = AdminInstruction::factory()->create(['departments' => ['sales']]);
        $this->post('/instructions/'.$instruction->id.'/production/complete')->assertNotFound();
        $this->get('/?department=production')->assertOk()->assertDontSee($instruction->body);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/admin/instructions', ['body' => '', 'departments' => ['finance']])->assertSessionHasErrors(['body', 'departments.0']);
    }
}
