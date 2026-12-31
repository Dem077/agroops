<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VoiceCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CallHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_video_calls_record_durations_and_history_is_visible_only_to_participants(): void
    {
        $caller = User::factory()->create();
        $callee = User::factory()->create();
        $outside = User::factory()->create();
        $this->actingAs($callee)->postJson('/communication/presence');
        $id = $this->actingAs($caller)->postJson('/calls', ['callee_id' => $callee->id, 'call_type' => 'video', 'offer' => ['type' => 'offer', 'sdp' => "v=0\r\ns=Video\r\n"]])->assertCreated()->assertJsonPath('call_type', 'video')->json('id');
        $this->actingAs($callee)->patchJson('/calls/'.$id, ['action' => 'accept', 'answer' => ['type' => 'answer', 'sdp' => "v=0\r\ns=Answer\r\n"]])->assertOk();
        $this->travel(35)->seconds();
        $this->actingAs($caller)->patchJson('/calls/'.$id, ['action' => 'end'])->assertOk()->assertJsonPath('duration_seconds', 35);
        $call = VoiceCall::findOrFail($id);
        $this->assertNotNull($call->answered_at);
        $this->assertNotNull($call->ended_at);
        $this->assertNull($call->offer);
        $this->get('/calls/history')->assertOk()->assertSee($callee->name)->assertSee('Outgoing video');
        $this->actingAs($outside)->get('/calls/history')->assertOk()->assertDontSee($callee->name);
        $this->getJson('/calls/'.$id)->assertNotFound();
    }

    public function test_unanswered_calls_become_missed_once_and_notify_the_receiver(): void
    {
        $caller = User::factory()->create();
        $callee = User::factory()->create();
        $this->actingAs($callee)->postJson('/communication/presence');
        $id = $this->actingAs($caller)->postJson('/calls', ['callee_id' => $callee->id, 'offer' => ['type' => 'offer', 'sdp' => 'fixture-offer']])->json('id');
        $this->travel(46)->seconds();
        $this->getJson('/calls/'.$id)->assertJsonPath('status', 'missed');
        $this->getJson('/calls/'.$id)->assertJsonPath('status', 'missed');
        $this->assertSame(1, $callee->notifications()->get()->filter(fn ($note) => $note->data['missed'] ?? false)->count());
        $this->assertDatabaseCount('call_signals', 0);
    }
}
