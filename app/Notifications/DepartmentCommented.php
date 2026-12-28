<?php

namespace App\Notifications;

use App\Models\DepartmentComment;
use App\Support\BoardSchema;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class DepartmentCommented extends Notification
{
    public function __construct(public DepartmentComment $comment) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'comment', 'comment_id' => $this->comment->id, 'department' => $this->comment->department, 'department_title' => BoardSchema::departments()[$this->comment->department], 'board_date' => $this->comment->board_date->format('Y-m-d'), 'author' => $this->comment->author->name, 'excerpt' => Str::limit($this->comment->body, 140)];
    }
}
