<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class AccountRequested extends Notification
{
    public function __construct(public User $user) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'access', 'user_id' => $this->user->id, 'author' => $this->user->name, 'excerpt' => 'New account awaiting department and access approval.'];
    }
}
