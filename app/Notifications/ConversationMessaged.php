<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class ConversationMessaged extends Notification
{
    public function __construct(public Message $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'message', 'conversation_id' => $this->message->conversation_id, 'message_id' => $this->message->id, 'author' => $this->message->author->name, 'excerpt' => Str::limit($this->message->body ?: 'Sent an attachment', 140)];
    }
}
