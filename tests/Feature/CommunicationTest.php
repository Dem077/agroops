<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VoiceCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunicationTest extends TestCase
{
    use RefreshDatabase;

    private function person(): User
    {
        return User::factory()->create(['role' => 'staff', 'department' => 'production']);
    }

    private function offer(User $recipient): array
    {
        return ['callee_id' => $recipient->id, 'offer' => ['type' => 'offer', 'sdp' => "v=0\r\ns=Fixture\r\n"]];
    }

    public function test_presence_requires_approved_access_and_expires_when_staff_go_offline(): void
    {
        $this->getJson('/calls')->assertUnauthorized();
        $this->postJson('/communication/presence')->assertUnauthorized();
        $staff = $this->person();
        $colleague = $this->person();
        $this->actingAs($colleague)->postJson('/communication/presence')->assertOk();
        $this->actingAs($staff)->postJson('/communication/presence', ['users' => [$colleague->id]])->assertOk()->assertJsonPath('online.0', $colleague->id);
        $this->actingAs($colleague)->post('/logout')->assertRedirect('/login');
        $this->actingAs($staff);
        $this->postJson('/communication/presence', ['users' => [$colleague->id]])->assertOk()->assertExactJson(['online' => []]);
        $colleague->update(['approved_at' => null, 'role' => 'pending']);
        $this->actingAs($colleague)->postJson('/communication/presence')->assertForbidden();
        $this->getJson('/calls')->assertForbidden();
    }

    public function test_only_call_participants_can_exchange_signals_accept_or_end_a_call(): void
    {
        $caller = $this->person();
        $callee = $this->person();
        $outside = $this->person();
        $this->actingAs($callee)->postJson('/communication/presence')->assertOk();
        $response = $this->actingAs($caller)->postJson('/calls', $this->offer($callee))->assertCreated()->assertJsonPath('incoming', false);
        $id = $response->json('id');
        $this->assertDatabaseHas('voice_calls', ['id' => $id, 'caller_id' => $caller->id, 'callee_id' => $callee->id, 'status' => 'ringing']);
        $this->actingAs($outside)->getJson('/calls/'.$id)->assertNotFound();
        $this->patchJson('/calls/'.$id, ['action' => 'end'])->assertNotFound();
        $this->postJson('/calls/'.$id.'/signals', ['candidate' => ['candidate' => 'outside']])->assertNotFound();
        $this->getJson('/calls')->assertExactJson(['call' => null]);
        $this->actingAs($caller)->patchJson('/calls/'.$id, ['action' => 'accept', 'answer' => ['type' => 'answer', 'sdp' => "v=0\r\ns=Answer\r\n"]])->assertForbidden();
        $this->postJson('/calls/'.$id.'/signals', ['candidate' => ['candidate' => 'test-candidate', 'sdpMid' => '0', 'sdpMLineIndex' => 0]])->assertOk();
        $this->getJson('/calls/'.$id)->assertJsonCount(0, 'signals');
        $this->actingAs($callee)->getJson('/calls')->assertJsonPath('call.id', $id)->assertJsonPath('call.incoming', true)->assertJsonPath('call.offer.sdp', "v=0\r\ns=Fixture\r\n");
        $this->getJson('/calls/'.$id)->assertJsonPath('signals.0.candidate.candidate', 'test-candidate');
        $this->patchJson('/calls/'.$id, ['action' => 'accept', 'answer' => ['type' => 'answer', 'sdp' => "v=0\r\ns=Answer\r\n"]])->assertOk()->assertJsonPath('status', 'accepted');
        $this->actingAs($caller)->getJson('/calls/'.$id)->assertJsonPath('answer.sdp', "v=0\r\ns=Answer\r\n");
        $this->patchJson('/calls/'.$id, ['action' => 'end'])->assertOk()->assertJsonPath('status', 'ended')->assertJsonPath('offer', null);
        $this->assertDatabaseCount('call_signals', 0);
        $this->postJson('/calls/'.$id.'/signals', ['candidate' => ['candidate' => 'late']])->assertConflict();
    }

    public function test_offline_invalid_pending_and_busy_recipients_cannot_be_called(): void
    {
        $caller = $this->person();
        $callee = $this->person();
        $other = $this->person();
        $this->actingAs($caller)->postJson('/calls', $this->offer($callee))->assertConflict()->assertJsonPath('message', 'This colleague is offline.');
        $this->postJson('/calls', [])->assertUnprocessable()->assertJsonValidationErrors(['callee_id', 'offer']);
        $this->postJson('/calls', $this->offer($caller))->assertUnprocessable();
        $this->actingAs($callee)->postJson('/communication/presence')->assertOk();
        $this->actingAs($caller)->postJson('/calls', $this->offer($callee))->assertCreated();
        $this->actingAs($other)->postJson('/calls', $this->offer($callee))->assertConflict()->assertJsonPath('message', 'One of you is already in a call.');
        $callee->update(['active' => false]);
        $this->postJson('/calls', $this->offer($callee))->assertUnprocessable();
        $callee->update(['active' => true, 'approved_at' => null, 'role' => 'pending']);
        $this->postJson('/calls', $this->offer($callee))->assertUnprocessable();
        $this->assertDatabaseCount('voice_calls', 2);
    }

    public function test_unanswered_and_abandoned_calls_expire_and_release_busy_status(): void
    {
        $caller = $this->person();
        $callee = $this->person();
        $this->actingAs($callee)->postJson('/communication/presence');
        $id = $this->actingAs($caller)->postJson('/calls', $this->offer($callee))->json('id');
        $this->travel(46)->seconds();
        $this->getJson('/calls/'.$id)->assertOk()->assertJsonPath('status', 'missed')->assertJsonPath('offer', null);
        $this->actingAs($callee)->postJson('/communication/presence');
        $id = $this->actingAs($caller)->postJson('/calls', $this->offer($callee))->assertCreated()->json('id');
        $this->actingAs($callee)->patchJson('/calls/'.$id, ['action' => 'accept', 'answer' => ['type' => 'answer', 'sdp' => 'answer']])->assertOk();
        $this->travel(91)->seconds();
        $this->getJson('/calls/'.$id)->assertOk()->assertJsonPath('status', 'failed')->assertJsonPath('answer', null);
        $this->assertSame(0, VoiceCall::whereIn('status', ['ringing', 'accepted'])->count());
    }

    public function test_recipient_can_decline_and_signaling_rejects_oversized_or_invalid_payloads(): void
    {
        $caller = $this->person();
        $callee = $this->person();
        $this->actingAs($callee)->postJson('/communication/presence');
        $id = $this->actingAs($caller)->postJson('/calls', $this->offer($callee))->assertCreated()->json('id');
        $this->postJson('/calls/'.$id.'/signals', ['candidate' => ['candidate' => str_repeat('x', 4097)]])->assertUnprocessable();
        $this->postJson('/calls/'.$id.'/signals', ['candidate' => ['candidate' => 'value', 'unexpected' => 'field']])->assertUnprocessable();
        $this->actingAs($callee)->patchJson('/calls/'.$id, ['action' => 'accept'])->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->patchJson('/calls/'.$id, ['action' => 'decline'])->assertOk()->assertJsonPath('status', 'rejected');
        $this->actingAs($caller)->getJson('/calls')->assertExactJson(['call' => null]);
        $this->assertDatabaseHas('voice_calls', ['id' => $id, 'status' => 'rejected', 'offer' => null]);
    }
}
