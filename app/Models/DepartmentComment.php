<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepartmentComment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['board_date' => 'date:Y-m-d'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
