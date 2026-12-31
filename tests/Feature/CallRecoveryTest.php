<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CallRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_participants_can_renegotiate_accepted_calls_and_sdp_is_not_trimmed(): void
    {
        $caller = User::factory()->create();
        $callee = User::factory()->create();
        $outside = User::factory()->create();
        $this->actingAs($callee)->postJson('/communication/presence');
        $id = $this->actingAs($caller)->postJson('/calls', ['callee_id' => $callee->id, 'offer' => ['type' => 'offer', 'sdp' => 'fixture-offer']])->json('id');
        $description = ['description' => ['type' => 'offer', 'sdp' => "v=0\r\ns=ICE restart\r\n"]];
        $this->postJson('/calls/'.$id.'/descriptions', $description)->assertConflict();
        $this->actingAs($callee)->patchJson('/calls/'.$id, ['action' => 'accept', 'answer' => ['type' => 'answer', 'sdp' => 'fixture-answer']])->assertOk();
        $this->actingAs($outside)->postJson('/calls/'.$id.'/descriptions', $description)->assertNotFound();
        $this->actingAs($caller)->postJson('/calls/'.$id.'/descriptions', $description)->assertOk();
        $this->actingAs($callee)->getJson('/calls/'.$id)->assertOk()->assertJsonPath('signals.0.type', 'offer')->assertJsonPath('signals.0.description.sdp', $description['description']['sdp']);
        $this->postJson('/calls/'.$id.'/descriptions', ['description' => ['type' => 'answer', 'sdp' => 'restart-answer']])->assertOk();
        $this->postJson('/calls/'.$id.'/descriptions', ['description' => ['type' => 'offer', 'sdp' => str_repeat('x', 65537)]])->assertUnprocessable();
        $this->patchJson('/calls/'.$id, ['action' => 'end'])->assertOk();
        $this->actingAs($caller)->postJson('/calls/'.$id.'/descriptions', $description)->assertConflict();
        $this->assertDatabaseCount('call_signals', 0);
    }
}
