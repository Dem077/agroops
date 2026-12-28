<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Notifications\ConversationMessaged;
use App\Services\BoardStore;
use App\Services\Realtime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProductionNoteController extends Controller
{
    public function store(Request $request, BoardStore $store): RedirectResponse
    {
        Gate::authorize('edit-department', 'production');
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'production_note' => 'required|string|max:4000', 'client_token' => 'required|uuid']);
        $body = 'Productions note · '.CarbonImmutable::parse($data['date'])->format('d M Y')."\n\n".$data['production_note'];
        DB::transaction(function () use ($request, $store, $data, $body): void {
            $conversation = Conversation::firstOrCreate(['system_key' => Conversation::DEPARTMENT_GROUP], ['type' => 'group', 'name' => 'Sales, Marketing, Operations & Productions', 'created_by' => $request->user()->id]);
            $conversation->syncDepartmentParticipants();
            $message = Message::firstOrCreate(['user_id' => $request->user()->id, 'client_token' => $data['client_token']], ['conversation_id' => $conversation->id, 'body' => $body]);
            abort_unless($message->conversation_id === $conversation->id && $message->body === $body, 409);
            if (! $message->wasRecentlyCreated) {
                return;
            }
            $section = $store->view($data['date'])['sections']['production'];
            $boardData = $section['data'];
            $boardData['note'] = $data['production_note'];
            $store->saveDepartment($data['date'], 'production', $boardData, $section['record']?->version ?? 0);
            $conversation->touch();
            $recipients = $conversation->participants()->get();
            foreach ($recipients as $recipient) {
                if ($recipient->id !== $request->user()->id) {
                    $recipient->notify(new ConversationMessaged($message));
                }
            }
            Realtime::users($recipients->modelKeys(), 'message', ['conversation_id' => $conversation->id, 'message_id' => $message->id]);
        });

        return back()->with('status', 'Productions note shared to the departments group chat.');
    }
}
