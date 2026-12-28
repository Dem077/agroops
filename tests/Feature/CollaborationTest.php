<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\DepartmentComment;
use App\Models\MessageAttachment;
use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CollaborationTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $role = 'staff', string $department = 'production'): User
    {
        return User::factory()->create(['role' => $role, 'department' => $role === 'admin' ? null : $department]);
    }

    private function conversation(User $a, User $b): Conversation
    {
        $conversation = Conversation::create(['type' => 'direct', 'created_by' => $a->id]);
        $conversation->participants()->attach([$a->id, $b->id]);

        return $conversation;
    }

    public function test_registration_cannot_self_approve_and_admin_assigns_access(): void
    {
        $admin = $this->person('admin');
        $this->post('/register', ['name' => 'New colleague', 'username' => 'new-colleague', 'email' => 'new@example.test', 'password' => 'test-password', 'password_confirmation' => 'test-password', 'role' => 'admin', 'department' => 'sales', 'approved_at' => now()])->assertRedirect('/profile');
        $new = User::where('username', 'new-colleague')->first();
        $this->assertSame('pending', $new->role);
        $this->assertNull($new->department);
        $this->assertNull($new->approved_at);
        $this->get('/')->assertRedirect('/profile');
        $this->get('/messages')->assertRedirect('/profile');
        $this->assertSame(1, $admin->unreadNotifications()->count());
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('New colleague');
        $this->put('/admin/users/'.$new->id, ['role' => 'staff', 'department' => 'sales', 'active' => true])->assertRedirect();
        $new->refresh();
        $this->assertSame('staff', $new->role);
        $this->assertSame('sales', $new->department);
        $this->assertNotNull($new->approved_at);
        $this->assertDatabaseHas('staff_members', ['user_id' => $new->id, 'department' => 'sales', 'name' => 'New colleague']);
        $this->actingAs($new)->get('/')->assertOk();
        $this->get('/messages')->assertOk();
        $this->put('/admin/users/'.$admin->id, ['role' => 'staff', 'department' => 'sales', 'active' => true])->assertForbidden();
    }

    public function test_profiles_cannot_change_roles_or_departments_and_staff_cannot_see_contact_details(): void
    {
        $staff = $this->person();
        $this->actingAs($staff)->put('/profile', ['name' => 'Updated name', 'email' => $staff->email, 'phone' => '+960 7771234', 'designation' => 'Officer', 'role' => 'admin', 'department' => 'sales'])->assertRedirect();
        $staff->refresh();
        $this->assertSame('staff', $staff->role);
        $this->assertSame('production', $staff->department);
        $this->assertSame('Officer', $staff->designation);
        StaffMember::create(['department' => 'sales', 'name' => 'Other person', 'normalized_name' => 'other person', 'phone' => '+960 9991122', 'designation' => 'Manager']);
        $this->get('/staff')->assertOk()->assertSee('Other person')->assertSee('Manager')->assertDontSee('+960 9991122');
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_hod_comments_notify_target_hod_and_admin_and_do_not_duplicate(): void
    {
        $author = $this->person('hod', 'production');
        $target = $this->person('hod', 'sales');
        $admin = $this->person('admin');
        $staff = $this->person('staff', 'sales');
        $data = ['body' => 'Please confirm dispatch.', 'board_date' => today()->format('Y-m-d'), 'client_token' => (string) Str::uuid()];
        $this->actingAs($author)->post('/departments/sales/comments', $data)->assertRedirect();
        $this->post('/departments/sales/comments', $data)->assertRedirect();
        $this->assertDatabaseCount('department_comments', 1);
        $this->assertSame(1, $target->unreadNotifications()->count());
        $this->assertSame(1, $admin->unreadNotifications()->count());
        $this->assertSame(0, $author->unreadNotifications()->count());
        $this->assertSame(0, $staff->unreadNotifications()->count());
        $this->actingAs($staff)->get('/comments/'.DepartmentComment::first()->id)->assertOk()->assertSee('Please confirm dispatch.');
        $this->post('/departments/sales/comments', [...$data, 'client_token' => (string) Str::uuid()])->assertForbidden();
        $notification = $target->notifications()->first();
        $this->post('/notifications/'.$notification->id.'/read')->assertNotFound();
        $this->actingAs($target)->getJson('/notifications/count')->assertOk()->assertJsonPath('unread', 1);
        $this->post('/notifications/'.$notification->id.'/read')->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_direct_and_group_chats_enforce_membership_and_notify_participants(): void
    {
        $a = $this->person();
        $b = $this->person('staff', 'sales');
        $c = $this->person('hod', 'operations');
        $outsider = $this->person('admin');
        $this->actingAs($a)->post('/messages', ['type' => 'direct', 'participants' => [$b->id]])->assertRedirect();
        $direct = Conversation::first();
        $this->post('/messages', ['type' => 'direct', 'participants' => [$b->id]])->assertRedirect();
        $this->assertDatabaseCount('conversations', 1);
        $this->postJson('/messages/'.$direct->id, ['body' => 'Private update', 'client_token' => (string) Str::uuid()])->assertOk();
        $this->actingAs($b)->get('/messages/'.$direct->id)->assertOk()->assertSee('Private update');
        $this->actingAs($outsider)->getJson('/messages/inbox')->assertOk()->assertJsonCount(0, 'conversations');
        $this->get('/messages/'.$direct->id)->assertNotFound();
        $this->getJson('/messages/'.$direct->id.'/updates')->assertNotFound();
        $this->postJson('/messages/'.$direct->id, ['body' => 'Cannot inject', 'client_token' => (string) Str::uuid()])->assertNotFound();
        $this->actingAs($a)->post('/messages', ['type' => 'group', 'name' => 'Dispatch team', 'participants' => [$b->id, $c->id]])->assertRedirect();
        $group = Conversation::where('type', 'group')->first();
        $this->assertSame(3, $group->participants()->count());
        $token = (string) Str::uuid();
        $this->postJson('/messages/'.$group->id, ['body' => 'Group update', 'client_token' => $token])->assertOk();
        $this->postJson('/messages/'.$group->id, ['body' => 'Group update', 'client_token' => $token])->assertOk();
        $this->assertSame(1, $group->messages()->count());
        $this->assertSame(1, $c->unreadNotifications()->count());
        $this->actingAs($c)->getJson('/messages/'.$group->id.'/updates?after=0&mark_read=1')->assertOk()->assertJsonPath('messages.0.body', 'Group update');
        $this->assertSame(0, $c->unreadNotifications()->count());
        $this->get('/notifications')->assertOk();
        $this->get('/messages')->assertOk()->assertSee('Dispatch team');
        $this->get('/messages/'.$group->id)->assertOk()->assertSee('Message the group…');
        $this->postJson('/messages/'.$group->id, ['body' => 'Reply from another group member', 'client_token' => (string) Str::uuid()])->assertOk();
        $this->actingAs($b)->getJson('/messages/'.$group->id.'/updates?after=0')->assertOk()->assertJsonPath('messages.1.body', 'Reply from another group member');
        $this->getJson('/messages/inbox')->assertOk()->assertJsonPath('conversations.0.label', 'Dispatch team')->assertJsonPath('conversations.0.preview', 'Reply from another group member');
    }

    public function test_uploads_are_private_and_html_svg_and_oversized_files_are_rejected(): void
    {
        Storage::fake('local');
        $a = $this->person();
        $b = $this->person();
        $outside = $this->person('admin');
        $chat = $this->conversation($a, $b);
        $this->actingAs($a)->post('/messages/'.$chat->id, ['client_token' => (string) Str::uuid(), 'attachments' => [UploadedFile::fake()->image('photo.jpg'), UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')]])->assertRedirect();
        $this->assertDatabaseCount('message_attachments', 2);
        foreach (MessageAttachment::all() as $file) {
            Storage::disk('local')->assertExists($file->path);
        }
        $file = MessageAttachment::where('original_name', 'report.pdf')->first();
        $this->actingAs($b)->get('/attachments/'.$file->id)->assertOk()->assertDownload('report.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($outside)->get('/attachments/'.$file->id)->assertNotFound();
        foreach ([UploadedFile::fake()->create('script.html', 1, 'text/html'), UploadedFile::fake()->create('vector.svg', 1, 'image/svg+xml'), UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')] as $bad) {
            $this->actingAs($a)->postJson('/messages/'.$chat->id, ['client_token' => (string) Str::uuid(), 'attachments' => [$bad]])->assertUnprocessable();
        }
        $this->assertDatabaseCount('message_attachments', 2);
    }

    public function test_pending_or_deactivated_accounts_cannot_be_added_to_chats(): void
    {
        $owner = $this->person();
        $pending = $this->person();
        $pending->update(['role' => 'pending', 'approved_at' => null]);
        $inactive = $this->person();
        $inactive->update(['active' => false]);
        foreach ([$pending, $inactive] as $person) {
            $this->actingAs($owner)->postJson('/messages', ['type' => 'direct', 'participants' => [$person->id]])->assertUnprocessable();
        }
        $this->assertDatabaseCount('conversations', 0);
        $this->actingAs($pending)->getJson('/notifications/count')->assertForbidden();
    }
}
