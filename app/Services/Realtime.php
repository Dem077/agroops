<?php

namespace App\Services;

use App\Events\StaffRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Realtime
{
    public static function users(array $recipients, string $kind, array $data = []): void
    {
        DB::afterCommit(function () use ($recipients, $kind, $data): void {
            try {
                event(new StaffRealtime($recipients, $kind, $data));
            } catch (\Throwable $exception) {
                Log::warning('Realtime delivery unavailable; clients can reconnect or use fallback updates.', ['kind' => $kind]);
            }
        });
    }
}
