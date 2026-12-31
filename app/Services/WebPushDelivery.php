<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Models\VoiceCall;
use GuzzleHttp\Client;
use Illuminate\Notifications\DatabaseNotification;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushDelivery
{
    public function send(User $user, DatabaseNotification $notification): void
    {
        if (! config('warehouse.push.public_key') || ! config('warehouse.push.private_key')) {
            return;
        }
        $subscriptions = PushSubscription::where('user_id', $user->id)->get();
        if ($subscriptions->isEmpty()) {
            return;
        }
        $push = $this->makeClient();
        $data = $notification->data;
        $isCall = ($data['kind'] ?? '') === 'call';
        $target = match ($data['kind'] ?? '') {
            'call' => 'calls.history',
            'instruction' => ($data['completed'] ?? false) ? 'admin.dashboard' : 'board',
            default => 'notifications.index',
        };
        if ($isCall && ! ($data['missed'] ?? false)
            && ! VoiceCall::whereKey($data['call_id'])->where('status', 'ringing')->exists()) {
            return;
        }
        $payload = json_encode([
            'title' => $data['author'] ?? 'AgroNAT',
            'body' => $data['excerpt'] ?? 'You have a new notification.',
            'tag' => $notification->id,
            'url' => route($target, $target === 'board' ? ['department' => $data['department']] : [], false),
            'unread' => $user->unreadNotifications()->count(),
        ], JSON_THROW_ON_ERROR);
        foreach ($subscriptions as $subscription) {
            $push->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => 'aes128gcm',
            ]), $payload, ['TTL' => $isCall && ! ($data['missed'] ?? false) ? 45 : 3600, 'urgency' => $isCall ? 'high' : 'normal']);
        }
        $failed = false;
        foreach ($push->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                PushSubscription::where('user_id', $user->id)->where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
            } elseif (! $report->isSuccess()) {
                $failed = true;
            }
        }
        if ($failed) {
            throw new \RuntimeException('Some push notifications could not be delivered; retrying.');
        }
    }

    protected function makeClient(): WebPush
    {
        return new WebPush(['VAPID' => [
            'subject' => config('warehouse.push.subject'),
            'publicKey' => config('warehouse.push.public_key'),
            'privateKey' => config('warehouse.push.private_key'),
        ]], ['TTL' => 3600, 'urgency' => 'normal'], new Client(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false]));
    }
}
