<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    public const DEPARTMENT_GROUP = 'department-coordination';

    protected $guarded = [];

    public function syncDepartmentParticipants(): void
    {
        if ($this->system_key !== self::DEPARTMENT_GROUP) {
            return;
        }
        $ids = User::where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending')
            ->where(function ($query): void {
                $query->whereIn('department', ['sales', 'marketing', 'operations', 'production'])->orWhereIn('role', ['admin', 'hod']);
            })->pluck('id')->all();
        $this->participants()->sync($ids);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('last_read_message_id')->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function labelFor(User $viewer): string
    {
        return $this->type === 'group' ? $this->name : ($this->participants->firstWhere('id', '!=', $viewer->id)?->name ?? 'Direct message');
    }
}
