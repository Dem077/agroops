<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class CallEvent implements ShouldBroadcastNow
{
    /** @param list<int> $recipients */
    public function __construct(public array $recipients, public string $name, public string $callId, public string $status) {}

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('staff.'.$id), array_unique($this->recipients));
    }

    public function broadcastAs(): string
    {
        return $this->name;
    }

    public function broadcastWith(): array
    {
        return ['call_id' => $this->callId, 'status' => $this->status];
    }
}
