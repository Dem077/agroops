<?php

namespace App\Notifications;

use App\Models\AdminInstruction;
use App\Models\User;
use App\Support\BoardSchema;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class InstructionUpdated extends Notification
{
    public function __construct(public AdminInstruction $instruction, public User $actor, public string $department, public bool $completed = false) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'instruction', 'instruction_id' => $this->instruction->id, 'department' => $this->department,
            'author' => $this->actor->name, 'completed' => $this->completed,
            'excerpt' => ($this->completed ? BoardSchema::DEPARTMENTS[$this->department].' completed: ' : 'Admin instruction: ').Str::limit($this->instruction->body, 140)];
    }
}
