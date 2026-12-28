<?php

namespace App\Policies;

use App\Models\User;
use App\Support\BoardSchema;

class DepartmentBoardPolicy
{
    public function edit(User $user, string $department): bool
    {
        return array_key_exists($department, BoardSchema::DEPARTMENTS)
            && ($user->role === 'admin' || ($user->role === 'hod' && $user->department === $department));
    }

    public function metadata(User $user): bool
    {
        return $user->role === 'admin';
    }
}
