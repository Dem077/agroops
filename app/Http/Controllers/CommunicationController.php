<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VoiceCall;
use App\Services\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommunicationController extends Controller
{
    public function presence(Request $request): JsonResponse
    {
        $data = $request->validate(['users' => 'sometimes|array|max:250', 'users.*' => 'integer|min:1']);
        Cache::put('staff-online:'.$request->user()->id, true, 70);
        $online = User::whereIn('id', $data['users'] ?? [])->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending')->pluck('id')->filter(fn ($id) => Cache::has('staff-online:'.$id))->values();

        return response()->json(['online' => $online]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->expire();
        $call = VoiceCall::whereIn('status', ['ringing', 'active'])->where(fn ($query) => $query->where('caller_id', $request->user()->id)->orWhere('callee_id', $request->user()->id))->latest()->first();

        return response()->json(['call' => $call ? $this->payload($call, $request->user()) : null]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['callee_id' => ['required', 'integer', Rule::notIn([$request->user()->id]), Rule::exists('users', 'id')->where(fn ($query) => $query->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending'))], 'offer' => 'required|array:type,sdp', 'offer.type' => ['required', Rule::in(['offer'])], 'offer.sdp' => 'required|string|max:65536']);
        abort_unless(Cache::has('staff-online:'.$data['callee_id']), 409, 'This colleague is offline.');
        $this->expire();
        $call = DB::transaction(function () use ($request, $data) {
            $ids = [$request->user()->id, (int) $data['callee_id']];
            User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $busy = VoiceCall::whereIn('status', ['ringing', 'active'])->where(fn ($query) => $query->whereIn('caller_id', $ids)->orWhereIn('callee_id', $ids))->exists();
            abort_if($busy, 409, 'One of you is already in a call.');

            return VoiceCall::create(['caller_id' => $request->user()->id, 'callee_id' => $data['callee_id'], 'offer' => $data['offer'], 'caller_seen_at' => now()]);
        });

        Realtime::users([$call->caller_id, $call->callee_id], 'call', ['call_id' => $call->id]);

        return response()->json($this->payload($call, $request->user()), 201);
    }

    public function show(Request $request, VoiceCall $voiceCall): JsonResponse
    {
        $this->authorizeParticipant($request, $voiceCall);
        $request->validate(['after' => 'nullable|integer|min:0']);
        $this->expire();
        $voiceCall->refresh();
        if (in_array($voiceCall->status, ['ringing', 'active'], true)) {
            $voiceCall->update([$request->user()->id === $voiceCall->caller_id ? 'caller_seen_at' : 'callee_seen_at' => now()]);
        }
        $signals = DB::table('call_signals')->where('voice_call_id', $voiceCall->id)->where('user_id', '!=', $request->user()->id)->where('id', '>', $request->integer('after'))->orderBy('id')->limit(100)->get()->map(fn ($signal) => ['id' => $signal->id, 'candidate' => json_decode($signal->payload, true, flags: JSON_THROW_ON_ERROR)]);

        return response()->json([...$this->payload($voiceCall, $request->user()), 'signals' => $signals]);
    }

    public function update(Request $request, VoiceCall $voiceCall): JsonResponse
    {
        $this->authorizeParticipant($request, $voiceCall);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline', 'end'])], 'answer' => 'required_if:action,accept|array:type,sdp', 'answer.type' => ['required_with:answer', Rule::in(['answer'])], 'answer.sdp' => 'required_with:answer|string|max:65536']);
        $this->expire();
        DB::transaction(function () use ($voiceCall, $request, $data) {
            $call = VoiceCall::whereKey($voiceCall->id)->lockForUpdate()->firstOrFail();
            if ($data['action'] === 'end') {
                $call->update(['status' => 'ended', 'offer' => null, 'answer' => null]);
                DB::table('call_signals')->where('voice_call_id', $call->id)->delete();

                return;
            }
            abort_unless($call->callee_id === $request->user()->id, 403);
            abort_unless($call->status === 'ringing', 409, 'This call is no longer ringing.');
            $call->update($data['action'] === 'accept' ? ['status' => 'active', 'answer' => $data['answer'], 'callee_seen_at' => now()] : ['status' => 'declined', 'offer' => null, 'answer' => null]);
            if ($data['action'] === 'decline') {
                DB::table('call_signals')->where('voice_call_id', $call->id)->delete();
            }
        });

        Realtime::users([$voiceCall->caller_id, $voiceCall->callee_id], 'call', ['call_id' => $voiceCall->id]);

        return response()->json($this->payload($voiceCall->fresh(), $request->user()));
    }

    public function signal(Request $request, VoiceCall $voiceCall): JsonResponse
    {
        $this->authorizeParticipant($request, $voiceCall);
        $data = $request->validate(['candidate' => 'required|array:candidate,sdpMid,sdpMLineIndex,usernameFragment', 'candidate.candidate' => 'required|string|max:4096', 'candidate.sdpMid' => 'nullable|string|max:100', 'candidate.sdpMLineIndex' => 'nullable|integer|min:0|max:100', 'candidate.usernameFragment' => 'nullable|string|max:256']);
        DB::transaction(function () use ($voiceCall, $request, $data) {
            $call = VoiceCall::whereKey($voiceCall->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($call->status, ['ringing', 'active'], true), 409);
            abort_if(DB::table('call_signals')->where('voice_call_id', $call->id)->count() >= 500, 429);
            DB::table('call_signals')->insert(['voice_call_id' => $call->id, 'user_id' => $request->user()->id, 'payload' => json_encode($data['candidate'], JSON_THROW_ON_ERROR)]);
        });

        Realtime::users([$voiceCall->caller_id === $request->user()->id ? $voiceCall->callee_id : $voiceCall->caller_id], 'call', ['call_id' => $voiceCall->id]);

        return response()->json(['ok' => true]);
    }

    private function authorizeParticipant(Request $request, VoiceCall $call): void
    {
        abort_unless(in_array($request->user()->id, [$call->caller_id, $call->callee_id], true), 404);
    }

    private function payload(VoiceCall $call, User $viewer): array
    {
        $peer = User::findOrFail($viewer->id === $call->caller_id ? $call->callee_id : $call->caller_id);

        return ['id' => $call->id, 'status' => $call->status, 'incoming' => $viewer->id === $call->callee_id, 'peer' => ['id' => $peer->id, 'name' => $peer->name], 'offer' => $call->offer, 'answer' => $call->answer];
    }

    private function expire(): void
    {
        $expired = VoiceCall::where(fn ($query) => $query->where(fn ($ringing) => $ringing->where('status', 'ringing')->where('created_at', '<', now()->subSeconds(45)))->orWhere(fn ($active) => $active->where('status', 'active')->where(fn ($seen) => $seen->where('caller_seen_at', '<', now()->subSeconds(90))->orWhere('callee_seen_at', '<', now()->subSeconds(90)))))->pluck('id');
        if ($expired->isNotEmpty()) {
            VoiceCall::whereIn('id', $expired)->update(['status' => 'ended', 'offer' => null, 'answer' => null]);
            DB::table('call_signals')->whereIn('voice_call_id', $expired)->delete();
        }
    }
}
