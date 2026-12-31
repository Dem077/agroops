<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TurnCredentialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_turn_credentials_are_short_lived_per_user_and_do_not_expose_the_shared_secret(): void
    {
        config(['warehouse.turn.host' => 'turn.company.test', 'warehouse.turn.secret' => 'private-test-turn-secret', 'warehouse.turn.tls_port' => 5349, 'warehouse.turn.ttl' => 3600]);
        $this->getJson('/calls/config')->assertUnauthorized();
        $user = User::factory()->create();
        $result = $this->actingAs($user)->getJson('/calls/config')->assertOk()->assertJsonPath('relayConfigured', true)->assertJsonPath('iceTransportPolicy', 'all');
        $turn = $result->json('iceServers.1');
        $this->assertSame((now()->timestamp + 3600).':'.$user->id, $turn['username']);
        $this->assertSame(base64_encode(hash_hmac('sha1', $turn['username'], 'private-test-turn-secret', true)), $turn['credential']);
        $this->assertContains('turns:turn.company.test:5349?transport=tcp', $turn['urls']);
        $this->assertStringNotContainsString('private-test-turn-secret', $result->getContent());
        $this->travel(1)->minutes();
        $next = $this->getJson('/calls/config')->json('iceServers.1.username');
        $this->assertNotSame($turn['username'], $next);
        config(['warehouse.turn.force_relay' => true]);
        $this->getJson('/calls/config')->assertJsonPath('iceTransportPolicy', 'relay');
    }

    public function test_local_direct_call_configuration_is_valid_without_public_ice_servers(): void
    {
        config(['warehouse.turn.host' => null, 'warehouse.turn.secret' => null, 'warehouse.ice_servers' => []]);
        $this->actingAs(User::factory()->create())->getJson('/calls/config')->assertOk()->assertJsonPath('relayConfigured', false)->assertJsonCount(0, 'iceServers');
    }
}
