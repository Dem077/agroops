<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\ConversationMessaged;
use App\Support\BoardSchema;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DepartmentNotes
{
    public function share(User $author, string $department, string $date, string $note, string $token, BoardStore $store): void
    {
        $body = BoardSchema::DEPARTMENTS[$department].' note · '.CarbonImmutable::parse($date)->format('d M Y')."\n\n".$note;
        DB::transaction(function () use ($author, $department, $date, $note, $token, $store, $body): void {
            $conversation = Conversation::firstOrCreate(['system_key' => Conversation::DEPARTMENT_GROUP], ['type' => 'group', 'name' => 'Sales, Marketing, Operations & Production', 'created_by' => $author->id]);
            $conversation->syncDepartmentParticipants();
            $message = Message::firstOrCreate(['user_id' => $author->id, 'client_token' => $token], ['conversation_id' => $conversation->id, 'body' => $body]);
            abort_unless($message->conversation_id === $conversation->id && $message->body === $body, 409);
            if (! $message->wasRecentlyCreated) {
                return;
            }
            $section = $store->view($date)['sections'][$department];
            $data = $section['data'];
            $data['note'] = $note;
            $store->saveDepartment($date, $department, $data, $section['record']?->version ?? 0);
            $conversation->touch();
            $recipients = $conversation->participants()->get();
            foreach ($recipients as $recipient) {
                if ($recipient->id !== $author->id) {
                    $recipient->notify(new ConversationMessaged($message));
                }
            }
            Realtime::users($recipients->modelKeys(), 'message', ['conversation_id' => $conversation->id, 'message_id' => $message->id]);
        });
    }
}
