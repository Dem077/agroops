<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\DepartmentBoard;
use App\Models\Message;
use App\Models\User;
use App\Services\BoardStore;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionNotesTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return ['date' => '2026-12-28', 'production_note' => 'Harvest crews need crates from Operations.', 'client_token' => (string) Str::uuid()];
    }

    public function test_preparing_the_shared_group_is_idempotent_and_sends_no_messages(): void
    {
        User::factory()->create(['role' => 'admin']);
        User::factory()->create(['department' => 'sales']);
        $this->artisan('warehouse:department-chat')->assertSuccessful();
        $this->artisan('warehouse:department-chat')->assertSuccessful();
        $this->assertDatabaseCount('conversations', 1);
        $this->assertSame(2, Conversation::first()->participants()->count());
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_production_note_is_shared_to_one_department_group_and_preserves_schedule_data(): void
    {
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'production']);
        $members = collect(['sales', 'marketing', 'operations', 'production'])->map(fn ($department) => User::factory()->create(['department' => $department]));
        $admin = User::factory()->create(['role' => 'admin', 'department' => null]);
        $finance = User::factory()->create(['department' => 'finance']);
        User::factory()->create(['active' => false]);
        User::factory()->create(['approved_at' => null]);
        $data = BoardSchema::empty('production');
        $data['roster']['rows'][0] = ['Retained staff assignment', 'P', 'Harvest picking', '', '', '', '', '', ''];
        $data['tables']['forecast']['rows'] = [['Source', 'Papaya', '70', '2026-12-29', '', 'Planner']];
        DepartmentBoard::create(['department' => 'production', 'date' => '2026-12-28', 'data' => $data, 'version' => 1]);
        $payload = $this->payload();
        $this->actingAs($hod)->from('/production')->post('/production/notes', $payload)->assertRedirect('/production')->assertSessionHas('status', 'Production note shared to the departments group chat.');
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
        $conversation = Conversation::first();
        $this->assertSame('group', $conversation->type);
        $this->assertSame(6, $conversation->participants()->count());
        $this->assertSame("Production note · 28 Dec 2026\n\n".$payload['production_note'], Message::first()->body);
        $board = DepartmentBoard::first();
        $this->assertSame($data['roster']['rows'], $board->data['roster']['rows']);
        $this->assertSame($data['tables'], $board->data['tables']);
        $this->assertSame($payload['production_note'], $board->data['note']);
        foreach ($members->push($admin) as $member) {
            $this->assertSame(1, $member->unreadNotifications()->count());
            $this->actingAs($member)->get('/messages/'.$conversation->id)->assertOk()->assertSee($payload['production_note']);
        }
        $this->assertSame(0, $hod->unreadNotifications()->count());
        $this->assertSame(0, $finance->unreadNotifications()->count());
        $this->actingAs($finance)->get('/messages/'.$conversation->id)->assertNotFound();
        $this->actingAs($members->first())->post('/messages/'.$conversation->id, ['body' => 'Sales can provide the crates.', 'client_token' => (string) Str::uuid()])->assertRedirect();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_retries_do_not_repeat_group_messages_or_revert_a_newer_production_note(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['department' => 'sales']);
        $first = $this->payload();
        $this->actingAs($admin)->post('/production/notes', $first)->assertRedirect();
        $this->post('/production/notes', $first)->assertRedirect();
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame(1, $member->unreadNotifications()->count());
        $second = [...$this->payload(), 'production_note' => 'Updated harvest plan'];
        $this->post('/production/notes', $second)->assertRedirect();
        $this->post('/production/notes', $first)->assertRedirect();
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertSame('Updated harvest plan', DepartmentBoard::first()->data['note']);
        $this->post('/production/notes', [...$first, 'production_note' => 'Changed contents with a reused token'])->assertConflict();
        $this->assertSame('Updated harvest plan', DepartmentBoard::first()->data['note']);
    }

    public function test_group_membership_follows_current_departments_and_hods(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'department' => null]);
        $former = User::factory()->create(['department' => 'sales']);
        $this->actingAs($admin)->post('/production/notes', $this->payload())->assertRedirect();
        $group = Conversation::first();
        $former->update(['department' => 'finance']);
        $this->actingAs($former)->get('/messages/'.$group->id)->assertNotFound();
        $new = User::factory()->create(['department' => 'operations']);
        $this->actingAs($new)->getJson('/messages/inbox')->assertOk()->assertJsonPath('conversations.0.id', $group->id);
        $this->get('/messages/'.$group->id)->assertOk();
        $otherHod = User::factory()->create(['role' => 'hod', 'department' => 'finance']);
        $this->actingAs($otherHod)->get('/messages/'.$group->id)->assertOk();
        $this->assertFalse($group->participants()->where('users.id', $former->id)->exists());
    }

    public function test_only_production_hod_and_admin_can_share_valid_notes(): void
    {
        $payload = $this->payload();
        $this->post('/production/notes', $payload)->assertRedirect('/login');
        foreach ([['role' => 'staff', 'department' => 'production'], ['role' => 'hod', 'department' => 'sales']] as $attributes) {
            $this->actingAs(User::factory()->create($attributes))->post('/production/notes', $payload)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/production/notes', [])->assertSessionHasErrors(['production_note', 'date', 'client_token']);
        $this->post('/production/notes', [...$payload, 'production_note' => str_repeat('x', 4001)])->assertSessionHasErrors('production_note');
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_sales_note_uses_the_shared_group_and_survives_daily_updates(): void
    {
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'sales']);
        $operations = User::factory()->create(['department' => 'operations']);
        $data = BoardSchema::empty('sales');
        $data['tables']['orders']['rows'] = [['Buyer', 'Papaya', '2026-12-29T09:00', 'Sales lead', 'To do']];
        DepartmentBoard::create(['department' => 'sales', 'date' => '2026-12-28', 'data' => $data, 'version' => 1]);
        $payload = ['date' => '2026-12-28', 'department_note' => 'Sales confirmed tomorrow dispatch. Please prepare crates.', 'client_token' => (string) Str::uuid()];
        $this->actingAs($hod)->from('/?department=sales')->post('/departments/sales/notes', $payload)->assertRedirect('/?department=sales')->assertSessionHas('status', 'Sales note shared to the departments group chat.');
        $this->post('/departments/sales/notes', $payload)->assertRedirect();
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame("Sales note · 28 Dec 2026\n\n".$payload['department_note'], Message::first()->body);
        $this->assertSame(1, $operations->unreadNotifications()->count());
        $this->assertSame($data['tables'], DepartmentBoard::first()->data['tables']);
        $this->get('/?department=sales&date=2026-12-28')->assertOk()->assertSee('Sales note')->assertSee($payload['department_note'])->assertDontSee('Department discussions');
        $next = app(BoardStore::class)->view('2026-12-29')['sections']['sales']['data'];
        $this->assertSame($payload['department_note'], $next['note']);
        unset($data['note']);
        $data['metrics'][0] = '1200';
        $this->putJson('/boards/2026-12-28/sales', ['version' => 2, 'data' => $data])->assertOk();
        $this->assertSame($payload['department_note'], DepartmentBoard::first()->data['note']);
        $this->assertDatabaseCount('messages', 1);
        $this->actingAs($operations)->get('/messages/'.Conversation::first()->id)->assertOk()->assertSee($payload['department_note']);
        $this->post('/departments/sales/notes', [...$payload, 'client_token' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_department_notes_reject_wrong_department_hods_and_invalid_notes(): void
    {
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'production']);
        $payload = ['date' => '2026-12-28', 'department_note' => 'An update', 'client_token' => (string) Str::uuid()];
        $this->actingAs($hod)->post('/departments/sales/notes', $payload)->assertForbidden();
        $this->post('/departments/finance/notes', $payload)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/departments/sales/notes', [])->assertSessionHasErrors(['department_note', 'date', 'client_token']);
        $this->post('/departments/sales/notes', [...$payload, 'department_note' => str_repeat('x', 4001)])->assertSessionHasErrors('department_note');
        $this->assertDatabaseCount('messages', 0);
    }
}
