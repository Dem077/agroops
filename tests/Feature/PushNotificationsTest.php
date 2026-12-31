<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\VoiceCall;
use App\Notifications\IncomingCall;
use App\Services\WebPushDelivery;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Mockery;
use Tests\TestCase;

class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(): array
    {
        return ['endpoint' => 'https://fcm.googleapis.com/fcm/send/test-device', 'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('B', 22)]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['warehouse.push.public_key' => 'fixture-public-key', 'warehouse.push.private_key' => 'fixture-private-key', 'warehouse.push.subject' => 'https://staff.example']);
    }

    public function test_subscription_requires_approval_supports_device_reassignment_and_rejects_untrusted_endpoints(): void
    {
        $payload = $this->subscription();
        $this->postJson('/notifications/subscriptions', $payload)->assertUnauthorized();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->actingAs($first)->postJson('/notifications/subscriptions', $payload)->assertOk();
        $this->postJson('/notifications/subscriptions', $payload)->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->actingAs($second)->postJson('/notifications/subscriptions', $payload)->assertOk();
        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $second->id]);
        $this->actingAs($first)->deleteJson('/notifications/subscriptions', ['endpoint' => $payload['endpoint']])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
        foreach (['http://fcm.googleapis.com/send/test', 'https://127.0.0.1/private', 'https://fcm.googleapis.com.attacker.test/send', 'https://fcm.googleapis.com:8443/send'] as $url) {
            $this->postJson('/notifications/subscriptions', [...$payload, 'endpoint' => $url])->assertUnprocessable();
        }
        $this->postJson('/notifications/subscriptions', [...$payload, 'keys' => ['p256dh' => 'bad', 'auth' => 'bad']])->assertUnprocessable();
        $this->actingAs($second)->post('/logout', ['push_endpoint' => $payload['endpoint']])->assertRedirect('/login');
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_database_notifications_queue_push_and_the_feed_is_private(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $outside = User::factory()->create();
        $id = (string) Str::uuid();
        $user->notifications()->create(['id' => $id, 'type' => 'fixture', 'data' => ['author' => 'Fixture sender', 'excerpt' => 'Private update']]);
        $this->actingAs($user)->getJson('/notifications/count')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('latest.0.body', 'Private update');
        $this->actingAs($outside)->getJson('/notifications/count')->assertJsonPath('unread', 0)->assertJsonCount(0, 'latest');
        $call = VoiceCall::create(['caller_id' => $outside->id, 'callee_id' => $user->id, 'caller_seen_at' => now(), 'status' => 'ringing', 'call_type' => 'voice']);
        $user->notify(new IncomingCall($call));
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->userId === $user->id);
        $delivery = Mockery::mock(WebPushDelivery::class);
        $delivery->shouldReceive('send')->once()->withArgs(fn ($recipient, $notification) => $recipient->id === $user->id && $notification->id === $id);
        (new SendPushNotification($user->id, $id))->handle($delivery);
        $user->update(['active' => false]);
        (new SendPushNotification($user->id, $id))->handle($delivery);
    }

    public function test_expired_push_subscriptions_are_removed_without_affecting_other_users(): void
    {
        $user = User::factory()->create();
        $outside = User::factory()->create();
        $payload = $this->subscription();
        $record = PushSubscription::create(['user_id' => $user->id, 'endpoint_hash' => hash('sha256', $payload['endpoint']), 'endpoint' => $payload['endpoint'], 'public_key' => $payload['keys']['p256dh'], 'auth_token' => $payload['keys']['auth']]);
        $other = PushSubscription::create(['user_id' => $outside->id, 'endpoint_hash' => hash('sha256', 'other-endpoint'), 'endpoint' => 'https://fcm.googleapis.com/fcm/send/other-device', 'public_key' => $payload['keys']['p256dh'], 'auth_token' => $payload['keys']['auth']]);
        $notification = $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'fixture', 'data' => ['author' => 'Sender', 'excerpt' => 'Update']]);
        $report = new MessageSentReport(new Request('POST', $payload['endpoint']), new Response(410), false, 'Expired');
        $client = Mockery::mock(WebPush::class);
        $client->shouldReceive('queueNotification')->once();
        $client->shouldReceive('flush')->once()->andReturn((function () use ($report) {
            yield $report;
        })());
        $service = Mockery::mock(WebPushDelivery::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('makeClient')->andReturn($client);
        $service->send($user, $notification);
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $record->id]);
        $this->assertDatabaseHas('push_subscriptions', ['id' => $other->id]);
    }
}
