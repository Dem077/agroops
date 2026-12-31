<?php

namespace App\Http\Controllers;

use App\Http\Requests\CallDescriptionRequest;
use App\Http\Requests\StartCallRequest;
use App\Http\Requests\UpdateCallRequest;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\VoiceCall;
use App\Notifications\IncomingCall;
use App\Services\CallLifecycle;
use App\Services\Realtime;
use App\Services\TurnCredentials;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CommunicationController extends Controller
{
    public function presence(Request $request): JsonResponse
    {
        $data = $request->validate(['users' => 'sometimes|array|max:250', 'users.*' => 'integer|min:1']);
        $wasOnline = Cache::has('staff-online:'.$request->user()->id);
        Cache::put('staff-online:'.$request->user()->id, true, 70);
        if (! $wasOnline) {
            Realtime::presence($request->user()->id, true);
        }
        $online = User::whereIn('id', $data['users'] ?? [])->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending')->pluck('id')->filter(fn ($id) => Cache::has('staff-online:'.$id))->values();

        return response()->json(['online' => $online]);
    }

    public function configuration(Request $request, TurnCredentials $credentials): JsonResponse
    {
        return response()->json($credentials->forUser($request->user()))->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request, CallLifecycle $lifecycle): View
    {
        $lifecycle->expire();
        $calls = VoiceCall::with(['caller', 'callee'])->where(fn ($query) => $query
            ->where('caller_id', $request->user()->id)->orWhere('callee_id', $request->user()->id))
            ->latest()->paginate(25);

        return view('calls-history', ['calls' => $calls]);
    }

    public function index(Request $request, CallLifecycle $lifecycle): JsonResponse
    {
        $lifecycle->expire();
        $call = VoiceCall::whereIn('status', VoiceCall::ONGOING)->where(fn ($query) => $query->where('caller_id', $request->user()->id)->orWhere('callee_id', $request->user()->id))->latest()->first();

        return response()->json(['call' => $call ? $this->payload($call, $request->user()) : null]);
    }

    public function store(StartCallRequest $request, CallLifecycle $lifecycle): JsonResponse
    {
        $data = $request->validated();
        $canPush = config('warehouse.push.public_key') && config('warehouse.push.private_key') && PushSubscription::where('user_id', $data['callee_id'])->exists();
        abort_unless(Cache::has('staff-online:'.$data['callee_id']) || $canPush, 409, 'This colleague is offline.');
        $lifecycle->expire();
        $call = DB::transaction(function () use ($request, $data, $lifecycle): VoiceCall {
            $ids = [$request->user()->id, (int) $data['callee_id']];
            User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $busy = VoiceCall::whereIn('status', VoiceCall::ONGOING)->where(fn ($query) => $query->whereIn('caller_id', $ids)->orWhereIn('callee_id', $ids))->exists();
            $call = VoiceCall::create([
                'caller_id' => $request->user()->id, 'callee_id' => $data['callee_id'],
                'call_type' => $data['call_type'] ?? 'voice', 'status' => $busy ? 'busy' : 'initiated',
                'offer' => $busy ? null : $data['offer'], 'caller_seen_at' => now(), 'initiated_at' => now(),
                'ended_at' => $busy ? now() : null,
            ]);
            if (! $busy) {
                $lifecycle->announce($call, 'CallInitiated');
                $call->update(['status' => 'ringing']);
                $lifecycle->announce($call, 'CallRinging');
                User::findOrFail($call->callee_id)->notify(new IncomingCall($call));
            }

            return $call;
        });
        if ($call->status === 'busy') {
            return response()->json(['message' => 'One of you is already in a call.', 'call' => $this->payload($call, $request->user())], 409);
        }

        return response()->json($this->payload($call, $request->user()), 201);
    }

    public function show(Request $request, VoiceCall $voiceCall, CallLifecycle $lifecycle): JsonResponse
    {
        $this->authorizeParticipant($request, $voiceCall);
        $request->validate(['after' => 'nullable|integer|min:0']);
        $lifecycle->expire();
        $voiceCall->refresh();
        if (in_array($voiceCall->status, VoiceCall::ONGOING, true)) {
            $voiceCall->update([$request->user()->id === $voiceCall->caller_id ? 'caller_seen_at' : 'callee_seen_at' => now()]);
        }
        $signals = DB::table('call_signals')->where('voice_call_id', $voiceCall->id)->where('user_id', '!=', $request->user()->id)
            ->where('id', '>', $request->integer('after'))->orderBy('id')->limit(100)->get()->map(function ($signal): array {
                $payload = json_decode($signal->payload, true, flags: JSON_THROW_ON_ERROR);

                return ['id' => $signal->id, 'type' => $signal->type, ...($signal->type === 'candidate' ? ['candidate' => $payload] : ['description' => $payload])];
            });

        return response()->json([...$this->payload($voiceCall, $request->user()), 'signals' => $signals]);
    }

    public function update(UpdateCallRequest $request, VoiceCall $voiceCall, CallLifecycle $lifecycle): JsonResponse
    {
        $this->authorizeParticipant($request, $voiceCall);
        $data = $request->validated();
        $lifecycle->expire();
        $call = DB::transaction(function () use ($voiceCall, $request, $data, $lifecycle): VoiceCall {
            $call = VoiceCall::whereKey($voiceCall->id)->lockForUpdate()->firstOrFail();
            if (in_array($data['action'], ['end', 'fail'], true)) {
                $lifecycle->close($call, $data['action'] === 'fail' ? 'failed' : ($call->status === 'ringing' ? 'missed' : 'ended'));

                return $call;
            }
            abort_unless($call->callee_id === $request->user()->id, 403);
            abort_unless($call->status === 'ringing', 409, 'This call is no longer ringing.');
            if ($data['action'] === 'decline') {
                $lifecycle->close($call, 'rejected');
            } else {
                $call->update(['status' => 'accepted', 'answer' => $data['answer'], 'answered_at' => now(), 'callee_seen_at' => now()]);
                $lifecycle->announce($call, 'CallAccepted');
                $lifecycle->announce($call, 'WebRTCAnswer', [$call->caller_id]);
            }

            return $call;
        });

        return response()->json($this->payload($call, $request->user()));
    }

    public function signal(Request $request, VoiceCall $voiceCall, CallLifecycle $lifecycle): JsonResponse
    {
        $this->authorizeParticipant($request, $voiceCall);
        $data = $request->validate(['candidate' => 'required|array:candidate,sdpMid,sdpMLineIndex,usernameFragment', 'candidate.candidate' => 'required|string|max:4096', 'candidate.sdpMid' => 'nullable|string|max:100', 'candidate.sdpMLineIndex' => 'nullable|integer|min:0|max:100', 'candidate.usernameFragment' => 'nullable|string|max:256']);
        $this->saveSignal($voiceCall, $request->user(), 'candidate', $data['candidate'], $lifecycle);

        return response()->json(['ok' => true]);
    }

    public function description(CallDescriptionRequest $request, VoiceCall $voiceCall, CallLifecycle $lifecycle): JsonResponse
    {
        $this->authorizeParticipant($request, $voiceCall);
        $data = $request->validated();
        abort_unless($voiceCall->status === 'accepted', 409);
        $this->saveSignal($voiceCall, $request->user(), $data['description']['type'], $data['description'], $lifecycle);

        return response()->json(['ok' => true]);
    }

    private function saveSignal(VoiceCall $call, User $user, string $type, array $data, CallLifecycle $lifecycle): void
    {
        DB::transaction(function () use ($call, $user, $type, $data, $lifecycle): void {
            $call = VoiceCall::whereKey($call->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($call->status, VoiceCall::ONGOING, true), 409);
            abort_if($type !== 'candidate' && $call->status !== 'accepted', 409);
            abort_if(DB::table('call_signals')->where('voice_call_id', $call->id)->count() >= 1000, 429);
            DB::table('call_signals')->insert(['voice_call_id' => $call->id, 'user_id' => $user->id, 'type' => $type, 'payload' => json_encode($data, JSON_THROW_ON_ERROR)]);
            $lifecycle->announce($call, match ($type) {
                'offer' => 'WebRTCOffer', 'answer' => 'WebRTCAnswer', default => 'IceCandidate'
            }, [$user->id === $call->caller_id ? $call->callee_id : $call->caller_id]);
        });
    }

    private function authorizeParticipant(Request $request, VoiceCall $call): void
    {
        abort_unless(in_array($request->user()->id, [$call->caller_id, $call->callee_id], true), 404);
    }

    private function payload(VoiceCall $call, User $viewer): array
    {
        $peer = User::findOrFail($viewer->id === $call->caller_id ? $call->callee_id : $call->caller_id);

        return ['id' => $call->id, 'status' => $call->status, 'call_type' => $call->call_type, 'incoming' => $viewer->id === $call->callee_id,
            'answered_at' => $call->answered_at?->toIso8601String(), 'duration_seconds' => $call->duration_seconds,
            'peer' => ['id' => $peer->id, 'name' => $peer->name, 'department' => $peer->department, 'designation' => $peer->designation, 'avatar' => $peer->avatar_path ? route('profile.avatar', $peer) : null],
            'offer' => $call->offer, 'answer' => $call->answer];
    }
}
