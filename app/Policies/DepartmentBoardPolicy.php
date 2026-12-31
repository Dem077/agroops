<?php

namespace App\Policies;

use App\Models\User;
use App\Support\BoardSchema;

class DepartmentBoardPolicy
{
    public function edit(User $user, string $department): bool
    {
        return array_key_exists($department, BoardSchema::DEPARTMENTS)
            && $user->active && $user->approved_at !== null
            && ($user->role === 'admin' || (in_array($user->role, ['staff', 'hod'], true) && $user->department === $department));
    }

    public function metadata(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function schedule(User $user, string $department): bool
    {
        $staffNumbers = match ($department) {
            'production' => ['0098', '0092'],
            'sales' => ['0187'],
            'operations' => ['0042'],
            default => [],
        };

        return $user->active && $user->approved_at !== null
            && in_array($user->role, ['staff', 'hod', 'admin'], true)
            && $user->department === $department
            && in_array($user->staff_number, $staffNumbers, true);
    }
}
