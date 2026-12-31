<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\VoiceCall;
use Illuminate\Notifications\Notification;

class IncomingCall extends Notification
{
    public function __construct(public VoiceCall $call, public bool $missed = false) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'call', 'call_id' => $this->call->id, 'missed' => $this->missed,
            'author' => User::findOrFail($this->call->caller_id)->name,
            'excerpt' => ($this->missed ? 'Missed ' : 'Incoming ').$this->call->call_type.' call'];
    }
}
