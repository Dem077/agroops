<?php

namespace Tests\Feature;

use App\Events\StaffRealtime;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class RealtimeTest extends TestCase
{
    use RefreshDatabase;

    private function person(): User
    {
        return User::factory()->create(['role' => 'staff', 'department' => 'production']);
    }

    public function test_socket_channels_require_approval_and_only_authorize_the_users_own_private_channel(): void
    {
        $viewer = $this->person();
        $other = $this->person();
        $auth = ['channel_name' => 'private-staff.'.$viewer->id, 'socket_id' => '123.456'];
        $this->postJson('/broadcasting/auth', $auth)->assertUnauthorized();
        $this->actingAs($viewer)->postJson('/broadcasting/auth', $auth)->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('/broadcasting/auth', [...$auth, 'channel_name' => 'private-staff.'.$other->id])->assertForbidden();
        $this->postJson('/broadcasting/auth', [...$auth, 'channel_name' => 'private-unknown'])->assertForbidden();
        $this->postJson('/broadcasting/auth', [...$auth, 'socket_id' => 'invalid'])->assertUnprocessable();
        $presence = $this->postJson('/broadcasting/auth', [...$auth, 'channel_name' => 'presence-staff.online'])->assertOk()->json('channel_data');
        $this->assertSame(['user_id' => (string) $viewer->id, 'user_info' => ['id' => $viewer->id]], json_decode($presence, true));
        $viewer->update(['role' => 'pending', 'approved_at' => null]);
        $this->postJson('/broadcasting/auth', $auth)->assertForbidden();
        $other->update(['active' => false]);
        $this->actingAs($other)->postJson('/broadcasting/auth', [...$auth, 'channel_name' => 'presence-staff.online'])->assertForbidden();
    }

    public function test_group_messages_broadcast_committed_updates_to_members_without_exposing_message_contents(): void
    {
        Event::fake([StaffRealtime::class]);
        $author = $this->person();
        $recipient = $this->person();
        $colleague = $this->person();
        $outside = $this->person();
        $this->actingAs($author)->post('/messages', ['type' => 'group', 'name' => 'Fixture group', 'participants' => [$recipient->id, $colleague->id]])->assertRedirect();
        $conversation = Conversation::first();
        $data = ['body' => 'A private group update', 'client_token' => (string) Str::uuid()];
        $this->postJson('/messages/'.$conversation->id, $data)->assertOk();
        $this->postJson('/messages/'.$conversation->id, $data)->assertOk();
        $this->assertDatabaseCount('messages', 1);
        $ids = [$author->id, $recipient->id, $colleague->id];
        Event::assertDispatched(StaffRealtime::class, function (StaffRealtime $event) use ($ids, $conversation, $outside): bool {
            if ($event->kind !== 'message') {
                return false;
            }
            $this->assertEqualsCanonicalizing($ids, $event->recipients);
            $this->assertNotContains($outside->id, $event->recipients);
            $this->assertSame(['kind' => 'message', 'data' => ['conversation_id' => $conversation->id, 'message_id' => $conversation->messages()->first()->id]], $event->broadcastWith());
            $this->assertEqualsCanonicalizing(array_map(fn ($id) => 'private-staff.'.$id, $ids), array_map(fn ($channel) => $channel->name, $event->broadcastOn()));

            return true;
        });
        Event::assertDispatchedTimes(StaffRealtime::class, 4);
    }

    public function test_call_signals_are_pushed_only_to_the_other_call_participant(): void
    {
        Event::fake([StaffRealtime::class]);
        $caller = $this->person();
        $callee = $this->person();
        $this->actingAs($callee)->postJson('/communication/presence')->assertOk();
        $id = $this->actingAs($caller)->postJson('/calls', ['callee_id' => $callee->id, 'offer' => ['type' => 'offer', 'sdp' => "v=0\r\n"]])->assertCreated()->json('id');
        $this->postJson('/calls/'.$id.'/signals', ['candidate' => ['candidate' => 'fixture-candidate']])->assertOk();
        Event::assertDispatched(StaffRealtime::class, fn (StaffRealtime $event): bool => $event->kind === 'call' && $event->recipients === [$callee->id] && $event->broadcastWith() === ['kind' => 'call', 'data' => ['call_id' => $id]]);
    }

    public function test_chat_messages_still_save_if_the_socket_server_is_temporarily_unavailable(): void
    {
        Event::listen(StaffRealtime::class, function (): void {
            throw new \RuntimeException('Fixture socket failure');
        });
        $author = $this->person();
        $recipient = $this->person();
        $this->actingAs($author)->post('/messages', ['type' => 'direct', 'participants' => [$recipient->id]])->assertRedirect();
        $conversation = Conversation::first();
        $this->postJson('/messages/'.$conversation->id, ['body' => 'Retained despite connection failure', 'client_token' => (string) Str::uuid()])->assertOk();
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation->id, 'body' => 'Retained despite connection failure']);
    }
}
