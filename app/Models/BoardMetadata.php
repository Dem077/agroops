<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BoardMetadata extends Model
{
    protected $table = 'board_metadata';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'legacy_handovers' => 'array'];
    }
}
