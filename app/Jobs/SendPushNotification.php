<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\WebPushDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $userId, public string $notificationId) {}

    public function handle(WebPushDelivery $delivery): void
    {
        $user = User::whereKey($this->userId)->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending')->first();
        $notification = $user?->unreadNotifications()->whereKey($this->notificationId)->first();
        if ($notification) {
            $delivery->send($user, $notification);
        }
    }
}
