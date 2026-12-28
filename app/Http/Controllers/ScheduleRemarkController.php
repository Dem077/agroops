<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\StaffMember;
use App\Models\User;
use App\Notifications\ConversationMessaged;
use App\Services\Realtime;
use App\Support\BoardSchema;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class ScheduleRemarkController extends Controller
{
    public function store(Request $request, string $department): RedirectResponse
    {
        Gate::authorize('manage-staff', $department);
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'recipient_id' => 'nullable|integer|min:1',
            'body' => 'required|string|max:4000',
            'client_token' => 'required|uuid',
        ]);
        $members = StaffMember::where('department', $department)->where('active', true)->where('on_daily_board', true)->whereNotNull('user_id')->select('user_id');
        $recipients = User::whereIn('id', $members)->where('id', '!=', $request->user()->id)->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending');
        if (! empty($data['recipient_id'])) {
            $recipients->whereKey($data['recipient_id']);
        }
        $recipients = $recipients->get();
        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages(['recipient_id' => 'Choose an active staff account in this department.']);
        }
        $body = BoardSchema::DEPARTMENTS[$department].' schedule · '.CarbonImmutable::parse($data['date'])->format('d M Y')."\n\n".$data['body'];
        DB::transaction(function () use ($request, $data, $department, $recipients, $body): void {
            foreach ($recipients as $recipient) {
                $ids = [$request->user()->id, $recipient->id];
                sort($ids);
                $conversation = Conversation::firstOrCreate(['direct_key' => implode(':', $ids)], ['type' => 'direct', 'created_by' => $request->user()->id]);
                $conversation->participants()->syncWithoutDetaching($ids);
                $token = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $data['client_token'].':'.$department.':'.$data['date'].':'.$recipient->id);
                $message = Message::firstOrCreate(['user_id' => $request->user()->id, 'client_token' => $token], ['conversation_id' => $conversation->id, 'body' => $body]);
                abort_unless($message->conversation_id === $conversation->id && $message->body === $body, 409);
                if ($message->wasRecentlyCreated) {
                    $conversation->touch();
                    $recipient->notify(new ConversationMessaged($message));
                    Realtime::users($ids, 'message', ['conversation_id' => $conversation->id, 'message_id' => $message->id]);
                }
            }
        });

        return back()->with('status', 'Remark delivered to '.$recipients->count().' staff inbox'.($recipients->count() === 1 ? '.' : 'es.'));
    }
}
