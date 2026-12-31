<?php

namespace App\Services;

use App\Events\CallEvent;
use App\Models\User;
use App\Models\VoiceCall;
use App\Notifications\IncomingCall;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CallLifecycle
{
    public function announce(VoiceCall $call, string $name, ?array $recipients = null): void
    {
        $recipients ??= [$call->caller_id, $call->callee_id];
        Realtime::users($recipients, 'call', ['call_id' => $call->id]);
        $event = new CallEvent($recipients, $name, $call->id, $call->status);
        DB::afterCommit(function () use ($event, $name): void {
            try {
                event($event);
            } catch (\Throwable) {
                Log::warning('Call event unavailable; polling remains enabled.', ['event' => $name]);
            }
        });
    }

    public function close(VoiceCall $call, string $status): void
    {
        if (! in_array($call->status, VoiceCall::ONGOING, true)) {
            return;
        }
        $call->update([
            'status' => $status, 'ended_at' => now(), 'offer' => null, 'answer' => null,
            'duration_seconds' => $call->answered_at ? max(0, (int) $call->answered_at->diffInSeconds(now())) : 0,
        ]);
        DB::table('call_signals')->where('voice_call_id', $call->id)->delete();
        $this->announce($call, match ($status) {
            'missed' => 'CallMissed', 'rejected' => 'CallRejected', default => 'CallEnded',
        });
        if ($status === 'missed') {
            $recipient = User::whereKey($call->callee_id)->where('active', true)->whereNotNull('approved_at')->first();
            $recipient?->notify(new IncomingCall($call, true));
        }
    }

    public function expire(): void
    {
        $ids = VoiceCall::where(fn ($query) => $query
            ->where(fn ($ringing) => $ringing->where('status', 'ringing')->where('created_at', '<', now()->subSeconds(45)))
            ->orWhere(fn ($active) => $active->where('status', 'accepted')->where(fn ($seen) => $seen
                ->where('caller_seen_at', '<', now()->subSeconds(90))->orWhere('callee_seen_at', '<', now()->subSeconds(90)))))
            ->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $call = VoiceCall::whereKey($id)->lockForUpdate()->first();
                if ($call && (($call->status === 'ringing' && $call->created_at->lt(now()->subSeconds(45)))
                    || ($call->status === 'accepted' && ($call->caller_seen_at->lt(now()->subSeconds(90)) || $call->callee_seen_at?->lt(now()->subSeconds(90)))))) {
                    $this->close($call, $call->status === 'ringing' ? 'missed' : 'failed');
                }
            });
        }
    }
}
