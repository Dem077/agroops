<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoiceCall extends Model
{
    use HasUuids;

    protected $guarded = [];

    public const ONGOING = ['initiated', 'ringing', 'accepted'];

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

    public function callee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'callee_id');
    }

    protected function casts(): array
    {
        return ['offer' => 'array', 'answer' => 'array', 'caller_seen_at' => 'datetime', 'callee_seen_at' => 'datetime', 'initiated_at' => 'datetime', 'answered_at' => 'datetime', 'ended_at' => 'datetime', 'duration_seconds' => 'integer'];
    }
}
