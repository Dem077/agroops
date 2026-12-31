<?php

namespace App\Events;

use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class UserPresenceChanged implements ShouldBroadcastNow
{
    public function __construct(public int $userId, public bool $online) {}

    public function broadcastOn(): array
    {
        return [new PresenceChannel('staff.online')];
    }

    public function broadcastAs(): string
    {
        return $this->online ? 'UserOnline' : 'UserOffline';
    }

    public function broadcastWith(): array
    {
        return ['id' => $this->userId];
    }
}
