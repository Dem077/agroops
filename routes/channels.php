<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

$reverb = Broadcast::connection('reverb');
$reverb->channel('staff.online', fn (User $user): array|bool => $user->active && $user->approved_at && $user->role !== 'pending' ? ['id' => $user->id] : false);
$reverb->channel('staff.{id}', fn (User $user, string $id): bool => (string) $user->id === $id && $user->active && $user->approved_at && $user->role !== 'pending');
