<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DepartmentBoard extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'date' => 'date:Y-m-d', 'archived_at' => 'datetime'];
    }
}
