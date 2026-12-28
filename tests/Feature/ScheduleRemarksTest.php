<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduleRemarksTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = [], array $record = []): User
    {
        $user = User::factory()->create($attributes);
        StaffMember::create(['user_id' => $user->id, 'name' => $user->name, 'normalized_name' => mb_strtolower($user->name), 'department' => $user->department, 'active' => true, 'on_daily_board' => true, ...$record]);

        return $user;
    }

    private function payload(): array
    {
        return ['date' => '2026-12-28', 'body' => 'Please prepare the harvest crates before 09:00.', 'client_token' => (string) Str::uuid()];
    }

    public function test_hod_remark_reuses_private_chat_and_notifies_only_the_selected_staff_member(): void
    {
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'production']);
        $recipient = $this->member();
        $other = $this->member();
        $this->actingAs($hod)->post('/messages', ['type' => 'direct', 'participants' => [$recipient->id]])->assertRedirect();
        $conversation = Conversation::first();
        $payload = [...$this->payload(), 'recipient_id' => $recipient->id];
        $this->from('/production')->post('/schedule/production/remarks', $payload)->assertRedirect('/production')->assertSessionHas('status', 'Remark delivered to 1 staff inbox.');
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
        $message = Message::first();
        $this->assertSame($conversation->id, $message->conversation_id);
        $this->assertSame($hod->id, $message->user_id);
        $this->assertSame("Production schedule · 28 Dec 2026\n\n".$payload['body'], $message->body);
        $this->assertSame(1, $recipient->unreadNotifications()->count());
        $this->assertSame(0, $other->unreadNotifications()->count());
        $this->actingAs($recipient)->getJson('/messages/inbox')->assertOk()->assertJsonPath('conversations.0.unread', 1);
        $this->get('/messages/'.$conversation->id)->assertOk()->assertSee($payload['body']);
        $this->actingAs($other)->get('/messages/'.$conversation->id)->assertNotFound();
    }

    public function test_admin_department_remark_delivers_separate_chats_only_once_to_eligible_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'department' => null]);
        $first = $this->member();
        $second = $this->member();
        $this->member(['department' => 'sales']);
        $this->member(['active' => false]);
        $this->member(['approved_at' => null]);
        $this->member([], ['active' => false]);
        $this->member([], ['on_daily_board' => false]);
        $payload = $this->payload();
        $this->actingAs($admin)->from('/production')->post('/schedule/production/remarks', $payload)->assertRedirect('/production')->assertSessionHas('status', 'Remark delivered to 2 staff inboxes.');
        $this->post('/schedule/production/remarks', $payload)->assertRedirect();
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseCount('conversations', 2);
        $this->assertDatabaseCount('notifications', 2);
        foreach ([$first, $second] as $recipient) {
            $this->assertSame(1, $recipient->conversations()->count());
            $this->assertSame(1, $recipient->unreadNotifications()->count());
        }
        $this->post('/schedule/production/remarks', [...$payload, 'body' => 'Different remark with the same submission token'])->assertConflict();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_staff_and_other_department_hod_cannot_send_schedule_remarks(): void
    {
        $recipient = $this->member();
        $payload = [...$this->payload(), 'recipient_id' => $recipient->id];
        $this->post('/schedule/production/remarks', $payload)->assertRedirect('/login');
        $staff = User::factory()->create(['role' => 'staff']);
        $otherHod = User::factory()->create(['role' => 'hod', 'department' => 'sales']);
        foreach ([$staff, $otherHod] as $author) {
            $this->actingAs($author)->post('/schedule/production/remarks', $payload)->assertForbidden();
        }
        $this->assertDatabaseCount('messages', 0);
        $this->actingAs($staff)->get('/production')->assertOk()->assertDontSee('data-staff-remark-dialog');
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'production']);
        $this->actingAs($hod)->get('/production')->assertOk()->assertSee('Send private remark')->assertSee($recipient->name);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->assertTrue(Gate::forUser($hod)->allows('manage-staff', 'production'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-staff', 'production'));
        $this->assertFalse(Gate::forUser($otherHod)->allows('manage-staff', 'production'));
        $this->assertFalse(Gate::forUser($staff)->allows('manage-staff', 'production'));
    }

    public function test_invalid_or_foreign_recipients_and_invalid_content_do_not_send_messages(): void
    {
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'production']);
        $foreign = $this->member(['department' => 'sales']);
        $this->actingAs($hod)->post('/schedule/production/remarks', [...$this->payload(), 'recipient_id' => $foreign->id])->assertSessionHasErrors(['recipient_id' => 'Choose an active staff account in this department.']);
        $this->post('/schedule/production/remarks', $this->payload())->assertSessionHasErrors('recipient_id');
        $this->member();
        $this->post('/schedule/production/remarks', [])->assertSessionHasErrors(['body', 'date', 'client_token']);
        $this->post('/schedule/production/remarks', [...$this->payload(), 'body' => str_repeat('x', 4001)])->assertSessionHasErrors('body');
        $this->post('/schedule/production/remarks', [...$this->payload(), 'client_token' => 'not-a-uuid'])->assertSessionHasErrors('client_token');
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_each_schedule_remark_action_targets_the_staff_account_in_that_row(): void
    {
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'production']);
        $alice = $this->member(['name' => 'Schedule Alice']);
        $ben = $this->member(['name' => 'Schedule Ben']);
        $sales = $this->member(['name' => 'Other department', 'department' => 'sales']);
        $response = $this->actingAs($hod)->get('/production')->assertOk()->assertSee('Send private remark');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        foreach ([$alice, $ben] as $recipient) {
            $buttons = $xpath->query('//button[@data-staff-remark="'.$recipient->id.'"]');
            $this->assertCount(1, $buttons);
            $row = $buttons->item(0)->parentNode->parentNode;
            $name = $xpath->query('.//select[@data-col="0"]/option[@selected] | .//input[@data-col="0"]', $row)->item(0)->getAttribute('value');
            $this->assertSame($recipient->name, $name);
        }
        $this->assertCount(0, $xpath->query('//button[@data-staff-remark="'.$sales->id.'"]'));
        $this->actingAs($alice)->get('/production')->assertOk()->assertDontSee('data-staff-remark-dialog');
    }
}
