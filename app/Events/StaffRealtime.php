<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class StaffRealtime implements ShouldBroadcastNow
{
    public function __construct(public array $recipients, public string $kind, public array $data = []) {}

    public function broadcastOn(): array
    {
        return array_map(fn ($id) => new PrivateChannel('staff.'.$id), array_values(array_unique($this->recipients)));
    }

    public function broadcastAs(): string
    {
        return 'staff.realtime';
    }

    public function broadcastWith(): array
    {
        return ['kind' => $this->kind, 'data' => $this->data];
    }
}
